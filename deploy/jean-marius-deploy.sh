#!/usr/bin/env bash
# Déploiement continu de jean-marius.fr, sur le modèle d'archilan-deploy.sh.
# Lancé par jean-marius-deploy.timer (systemd), journaux dans journald :
#   journalctl -u jean-marius-deploy.service
#
#   jean-marius-deploy.sh [--dry-run] [--dir DOSSIER] [--retry-failed] [--allow-major]
#
# 1. verrou flock (une seule exécution à la fois ; la seconde sort sans rien faire) ;
# 2. reprise : si JM_VERSION (.env) diffère de la version déployée (.deploy-state), une exécution
#    a été interrompue : la version déployée est remise et relancée, puis on continue ;
# 3. lit la dernière release GitHub (tag vX.Y.Z) ; même version : sortie, rien n'est écrit ;
# 4. version en échec (.deploy-failed), version majeure différente, ou version plus ancienne :
#    sortie en code 0, avec une ligne IGNORÉE ou REFUS dans le journal ;
# 5. tire les images, pg_dump -Fc dans backups/, copie .env en .env.bak-avant-<version>,
#    écrit JM_VERSION, joue les migrations, relance api et web (+ compose.live.yaml si JM_LIVE=1) ;
# 6. attend au plus JM_HEALTH_TIMEOUT secondes (300) qu'api et web soient healthy et que
#    /api/health et la page d'accueil répondent depuis le conteneur web ; écrit alors .deploy-state ;
# 7. en cas d'échec : remet l'ancienne JM_VERSION, relance, note la version dans .deploy-failed
#    et sort en erreur.
#
# Fichiers d'état (dossier de la stack) :
# - .deploy-state : « deployed=X.Y.Z », écrit SEULEMENT après un contrôle de santé réussi. Ne pas
#   changer JM_VERSION à la main : au passage suivant, le script remettrait la version déployée.
# - .deploy-failed : « X.Y.Z », la version revenue en arrière. Elle n'est plus retentée (sinon le
#   timer la redéploierait toutes les 15 minutes) ; une release plus récente la remplace, et le
#   fichier disparaît au premier déploiement réussi. Pour la retenter : --retry-failed, ou
#   supprimer le fichier.
#
# Options :
# - --retry-failed : retente la version notée dans .deploy-failed ;
# - --allow-major : accepte un changement de version majeure (déploiement manuel d'une majeure,
#   avec la même procédure : sauvegarde, migrations, santé, retour arrière).
#
# Choix assumés :
# - Refus d'une majeure, version ignorée, verrou pris : code 0. Le timer ne passe pas en échec
#   toutes les 15 minutes pour une situation connue et journalisée.
# - Retour arrière : les images seulement. La base n'est jamais restaurée automatiquement (les
#   migrations sont supposées compatibles avec la version précédente, comme pour ArchiLAN) ; le
#   chemin de la sauvegarde est journalisé pour une restauration manuelle (README).
# - Sans .deploy-state (installation antérieure à ce fichier, ou première installation tuée) :
#   si JM_VERSION est en place et saine, elle est adoptée comme version déployée ; sinon
#   l'installation est considérée comme interrompue et reprise depuis le début.
#
# Projet Compose : toujours jean-marius-v2 (-p), quel que soit COMPOSE_PROJECT_NAME.
# Variables de test : JM_COMPOSE_PROJECT (projet jm-smoke), JM_RELEASE_URL (file:// accepté),
# JM_SKIP_PULL=1 (images locales), JM_HEALTH_TIMEOUT (secondes).
set -euo pipefail

# Sauvegardes et copies de .env : lisibles par debian seulement (données personnelles, secrets).
umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DRY_RUN=0
RETRY_FAILED=0
ALLOW_MAJOR=0

usage() {
  sed -n '2,/^set -euo/p' "${BASH_SOURCE[0]}" | sed -e '$d' -e 's/^# \{0,1\}//'
}

while [ "$#" -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --retry-failed) RETRY_FAILED=1 ;;
    --allow-major) ALLOW_MAJOR=1 ;;
    --dir)
      [ "$#" -ge 2 ] || { echo "--dir attend un dossier" >&2; exit 2; }
      DIR="$2"
      shift
      ;;
    -h | --help) usage; exit 0 ;;
    *) echo "Option inconnue : $1" >&2; usage >&2; exit 2 ;;
  esac
  shift
done

PROJECT="${JM_COMPOSE_PROJECT:-jean-marius-v2}"
RELEASE_URL="${JM_RELEASE_URL:-https://api.github.com/repos/MasterKafey/jean-marius.fr/releases/latest}"
HEALTH_TIMEOUT="${JM_HEALTH_TIMEOUT:-300}"
ENV_FILE="$DIR/.env"
LOCK_FILE="$DIR/.deploy.lock"
STATE_FILE="$DIR/.deploy-state"
FAILED_FILE="$DIR/.deploy-failed"
BACKUP_DIR="$DIR/backups"
# La version vient toujours de .env, jamais de l'environnement du shell (qui primerait pour Compose).
unset JM_VERSION

log() {
  printf '%s [jean-marius-deploy] %s\n' "$(date '+%Y-%m-%dT%H:%M:%S%z')" "$*"
}

die() {
  log "ERREUR : $*"
  exit 1
}

[ -f "$ENV_FILE" ] || die "$ENV_FILE introuvable (modèle : .env.example)."
[ -f "$DIR/compose.prod.yaml" ] || die "$DIR/compose.prod.yaml introuvable."

# Valeur d'une clé d'un fichier KEY=VALUE (dernière occurrence, guillemets retirés).
file_get() {
  local value
  [ -f "$2" ] || return 0
  value="$(grep -E "^$1=" "$2" | tail -n 1 | cut -d= -f2-)" || true
  value="${value%\"}"
  value="${value#\"}"
  printf '%s' "$value"
}

env_get() {
  file_get "$1" "$ENV_FILE"
}

# Remplace un fichier de façon atomique par le contenu lu sur l'entrée standard (droits conservés).
atomic_write() {
  local tmp
  tmp="$(mktemp "$1.tmp.XXXXXX")"
  cat > "$tmp"
  if [ -f "$1" ]; then chmod --reference="$1" "$tmp" 2> /dev/null || true; fi
  mv -f "$tmp" "$1"
}

# Écrit KEY=VALUE dans .env de façon atomique.
env_set() {
  K="$1" V="$2" awk '
    index($0, ENVIRON["K"] "=") == 1 { if (!done) print ENVIRON["K"] "=" ENVIRON["V"]; done = 1; next }
    { print }
    END { if (!done) print ENVIRON["K"] "=" ENVIRON["V"] }
  ' "$ENV_FILE" | atomic_write "$ENV_FILE"
}

state_set_deployed() {
  printf 'deployed=%s\n' "$1" | atomic_write "$STATE_FILE"
}

# Lance une commande sous un environnement vidé, pour que .env fasse foi : l'interpolation de
# Compose donne la priorité à toute variable de l'environnement (shell, systemd, cron) sur
# --env-file, si bien qu'un DATABASE_URL ou un SITE_URL exporté remplacerait celui de .env.
# Restent PATH, HOME (configuration et greffons de docker), les DOCKER_* de connexion s'ils sont
# définis, puis les NOM=VALEUR passés en tête, explicitement.
docker_clean() {
  local keep=("PATH=$PATH") v
  for v in HOME DOCKER_HOST DOCKER_CONFIG DOCKER_CONTEXT DOCKER_CERT_PATH DOCKER_TLS_VERIFY; do
    if [ -n "${!v:-}" ]; then keep+=("$v=${!v}"); fi
  done
  env -i "${keep[@]}" "$@"
}

# docker compose sur la stack, environnement vidé. NOM=VALEUR en tête : variables transmises
# telles quelles (compose JM_VERSION=1.2.3 pull …).
compose() {
  local vars=() files=(-f "$DIR/compose.prod.yaml")
  while [[ "${1:-}" =~ ^[A-Za-z_][A-Za-z0-9_]*= ]]; do
    vars+=("$1")
    shift
  done
  if [ "$(env_get JM_LIVE)" = "1" ]; then
    files+=(-f "$DIR/compose.live.yaml")
  fi
  docker_clean "${vars[@]}" docker compose -p "$PROJECT" --project-directory "$DIR" \
    --env-file "$ENV_FILE" "${files[@]}" "$@"
}

# 0 si $1 > $2 (versions X.Y.Z).
version_gt() {
  local a1 a2 a3 b1 b2 b3
  IFS=. read -r a1 a2 a3 <<< "$1"
  IFS=. read -r b1 b2 b3 <<< "$2"
  if [ "$a1" -ne "$b1" ]; then [ "$a1" -gt "$b1" ]; return; fi
  if [ "$a2" -ne "$b2" ]; then [ "$a2" -gt "$b2" ]; return; fi
  [ "$a3" -gt "$b3" ]
}

is_version() {
  [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
}

# État de santé d'un service (healthy, unhealthy, starting) ou de son conteneur s'il n'en a pas.
service_health() {
  local cid
  cid="$(compose ps -q "$1" 2> /dev/null | head -n 1)"
  if [ -z "$cid" ]; then
    printf 'absent'
    return
  fi
  docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid" 2> /dev/null || printf 'absent'
}

# 0 quand api et web sont healthy, que /api/health (base comprise) répond depuis web par le réseau
# interne, et que la page d'accueil répond (le HEALTHCHECK du front ne vise que /robots.txt, qui ne
# rend aucune page). Échec immédiat si un service est déclaré unhealthy par Docker : son
# HEALTHCHECK a déjà échoué plusieurs fois de suite, inutile de laisser la version cassée en ligne
# 5 minutes. $1 (facultatif) : délai en secondes.
wait_healthy() {
  local deadline=$((SECONDS + ${1:-$HEALTH_TIMEOUT})) api web health home
  while :; do
    api="$(service_health api)"
    web="$(service_health web)"
    health=KO
    home=KO
    if [ "$api" = healthy ] && [ "$web" = healthy ]; then
      if compose exec -T web wget -q -T 5 -O /dev/null http://api:8080/api/health > /dev/null 2>&1; then
        health=OK
      fi
      if compose exec -T web wget -q -T 5 -O /dev/null http://127.0.0.1:3000/ > /dev/null 2>&1; then
        home=OK
      fi
      if [ "$health" = OK ] && [ "$home" = OK ]; then
        log "Santé OK (api : $api, web : $web, /api/health : OK, page d'accueil : OK)."
        return 0
      fi
    fi
    if [ "$api" = unhealthy ] || [ "$web" = unhealthy ] || [ "$api" = absent ] || [ "$web" = absent ]; then
      log "Santé KO : api $api, web $web."
      return 1
    fi
    if [ "$SECONDS" -ge "$deadline" ]; then
      log "Santé KO après ${1:-$HEALTH_TIMEOUT} s : api $api, web $web, /api/health $health, page d'accueil $home."
      return 1
    fi
    sleep 5
  done
}

# 0 si les conteneurs api et web tournent sur la version $1.
running_version_is() {
  local svc cid image
  for svc in api web; do
    cid="$(compose ps -q "$svc" 2> /dev/null | head -n 1)"
    [ -n "$cid" ] || return 1
    image="$(docker inspect -f '{{.Config.Image}}' "$cid" 2> /dev/null)" || return 1
    [ "${image##*:}" = "$1" ] || return 1
  done
}

# --- 1. Verrou ---
exec 9> "$LOCK_FILE"
if ! flock -n 9; then
  log "Un déploiement est déjà en cours (verrou $LOCK_FILE) : sortie sans rien faire."
  exit 0
fi

[ "$DRY_RUN" = 1 ] && log "Mode --dry-run : rien ne sera tiré, écrit ni relancé."

# --- 2. Reprise d'une exécution interrompue ---
current="$(env_get JM_VERSION)"
if [ -n "$current" ] && ! is_version "$current"; then
  die "JM_VERSION invalide dans .env : '$current'."
fi
deployed="$(file_get deployed "$STATE_FILE")"
if [ -n "$deployed" ] && ! is_version "$deployed"; then
  die "version déployée invalide dans $STATE_FILE : '$deployed'."
fi

if [ -z "$deployed" ] && [ -n "$current" ]; then
  # Pas d'état : installation antérieure à .deploy-state, ou première installation tuée.
  if running_version_is "$current" && wait_healthy 60; then
    log "Aucun état de déploiement : $current, en place et saine, est adoptée."
    [ "$DRY_RUN" = 1 ] || state_set_deployed "$current"
    deployed="$current"
  else
    log "REPRISE : aucun état de déploiement et $current n'est pas en place et saine :"
    log "REPRISE : installation interrompue, elle est reprise depuis le début."
    current=""
  fi
elif [ -n "$deployed" ] && { [ "$current" != "$deployed" ] || ! running_version_is "$deployed"; }; then
  log "REPRISE : exécution interrompue (JM_VERSION=${current:-vide}, version déployée $deployed)."
  if [ "$DRY_RUN" = 1 ]; then
    log "[dry-run] remettrait JM_VERSION=$deployed et relancerait api et web."
  else
    env_set JM_VERSION "$deployed"
    if compose up -d api web && wait_healthy; then
      log "REPRISE : $deployed est de nouveau en ligne."
    else
      die "REPRISE : $deployed ne repart pas, intervention manuelle requise."
    fi
  fi
  current="$deployed"
fi

# --- 3. Dernière release ---
release_json="$(curl -fsSL --max-time 30 -H 'Accept: application/vnd.github+json' "$RELEASE_URL")" \
  || die "lecture de la dernière release impossible ($RELEASE_URL)."
tag="$(printf '%s\n' "$release_json" \
  | sed -n 's/.*"tag_name"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -n 1)"
target="${tag#v}"
is_version "$target" || die "tag de release inattendu : '$tag' (attendu vX.Y.Z)."

if [ "$current" = "$target" ]; then
  log "Déjà à jour ($current) : rien à faire."
  exit 0
fi

# --- 4. Garde-fous ---
failed="$(head -n 1 "$FAILED_FILE" 2> /dev/null || true)"
if [ "$failed" = "$target" ] && [ "$RETRY_FAILED" != 1 ]; then
  log "IGNORÉE : $target est déjà revenue en arrière (.deploy-failed). Pour la retenter :"
  log "IGNORÉE : jean-marius-deploy.sh --retry-failed, ou supprimer $FAILED_FILE."
  exit 0
fi

if [ -n "$current" ]; then
  if [ "${current%%.*}" != "${target%%.*}" ] && [ "$ALLOW_MAJOR" != 1 ]; then
    log "REFUS : passage de version majeure $current -> $target. Déploiement manuel requis :"
    log "REFUS : jean-marius-deploy.sh --allow-major (README, « Production »)."
    exit 0
  fi
  if ! version_gt "$target" "$current"; then
    log "REFUS : la dernière release ($target) est plus ancienne que la version en place ($current)."
    exit 0
  fi
  log "Nouvelle version : $current -> $target."
else
  log "Première installation : $target."
fi

live="$(env_get JM_LIVE)"
if [ "$DRY_RUN" = 1 ]; then
  log "[dry-run] tirerait les images $target, sauvegarderait la base dans $BACKUP_DIR,"
  log "[dry-run] copierait .env en .env.bak-avant-$target, écrirait JM_VERSION=$target,"
  log "[dry-run] jouerait les migrations et relancerait api et web (JM_LIVE=${live:-0})."
  exit 0
fi

# --- 5. Mise à jour ---
if [ "${JM_SKIP_PULL:-0}" = 1 ]; then
  log "JM_SKIP_PULL=1 : images locales, pas de pull."
else
  log "Pull des images $target."
  compose JM_VERSION="$target" pull --quiet api web || die "pull des images $target impossible."
fi

log "Démarrage de la base (sans effet si elle tourne déjà)."
compose up -d --wait database || die "la base ne démarre pas."

mkdir -p "$BACKUP_DIR"
dump="$BACKUP_DIR/jm-$(date '+%Y%m%d-%H%M%S')-avant-$target.dump"
log "Sauvegarde de la base : $dump."
# Variables lues dans le conteneur : POSTGRES_* n'a pas à être dans l'environnement du script.
# shellcheck disable=SC2016
if ! compose exec -T database sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$dump.part"; then
  rm -f "$dump.part"
  die "sauvegarde impossible : déploiement annulé, rien n'a changé."
fi
mv -f "$dump.part" "$dump"

# Sans -p : la copie prend la date du jour, sinon la purge à 14 jours la supprimerait trop tôt.
cp "$ENV_FILE" "$DIR/.env.bak-avant-$target"
chmod 600 "$DIR/.env.bak-avant-$target"
env_set JM_VERSION "$target"
log "JM_VERSION=$target écrite (copie : .env.bak-avant-$target)."

rollback() {
  log "ÉCHEC : $1."
  printf '%s\n' "$target" | atomic_write "$FAILED_FILE"
  log "$target notée dans $FAILED_FILE : elle ne sera plus retentée (--retry-failed pour forcer)."
  if [ -z "$current" ]; then
    log "Aucune version précédente à restaurer (première installation) : intervention manuelle."
  else
    log "Retour arrière : JM_VERSION=$current."
    env_set JM_VERSION "$current"
    if compose up -d api web && wait_healthy; then
      log "Retour arrière réussi : $current est en ligne."
    else
      log "Retour arrière en échec : intervention manuelle requise."
    fi
  fi
  log "Base NON restaurée automatiquement. Sauvegarde d'avant la tentative : $dump"
  log "Restauration manuelle si besoin : voir README, « Production > Restaurer une sauvegarde »."
  exit 1
}

log "Migrations."
if ! compose run --rm --no-deps api php bin/console doctrine:migrations:migrate --no-interaction; then
  rollback "migrations en échec"
fi

log "Relance d'api et web ($target, JM_LIVE=${live:-0})."
if ! compose up -d api web; then
  rollback "relance d'api et web en échec"
fi

# --- 6. Santé ---
if ! wait_healthy; then
  rollback "contrôle de santé de $target en échec"
fi

state_set_deployed "$target"
rm -f "$FAILED_FILE"
log "Déploiement de $target terminé (.deploy-state : deployed=$target)."
