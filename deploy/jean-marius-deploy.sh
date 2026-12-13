#!/usr/bin/env bash
# Déploiement continu de jean-marius.fr, sur le modèle d'archilan-deploy.sh.
# Lancé par jean-marius-deploy.timer (systemd), journaux dans journald :
#   journalctl -u jean-marius-deploy.service
#
#   jean-marius-deploy.sh [--dry-run] [--dir DOSSIER]
#
# 1. verrou flock (une seule exécution à la fois ; la seconde sort sans rien faire) ;
# 2. lit la dernière release GitHub (tag vX.Y.Z) ; même version : sortie, rien n'est écrit ;
# 3. version majeure différente, ou version plus ancienne : refus, code 0 (voir plus bas) ;
# 4. tire les images, pg_dump -Fc dans backups/, copie .env en .env.bak-avant-<version>,
#    écrit JM_VERSION, joue les migrations, relance api et web (+ compose.live.yaml si JM_LIVE=1) ;
# 5. attend au plus JM_HEALTH_TIMEOUT secondes (300) qu'api et web soient healthy et que
#    /api/health réponde depuis le conteneur web ;
# 6. en cas d'échec : remet l'ancienne JM_VERSION, relance, et sort en erreur.
#
# Choix assumés :
# - Refus d'une version majeure : code 0 et une ligne « REFUS » dans le journal. Le timer ne passe
#   pas en échec toutes les 15 minutes ; le déploiement d'une majeure se fait à la main
#   (JM_VERSION dans .env, puis ce script, ou les commandes de l'étape 4).
# - Retour arrière : les images seulement. La base n'est jamais restaurée automatiquement (les
#   migrations sont supposées compatibles avec la version précédente, comme pour ArchiLAN) ; le
#   chemin de la sauvegarde est journalisé pour une restauration manuelle (README).
#
# Variables de test : JM_RELEASE_URL (file:// accepté), JM_SKIP_PULL=1 (images locales),
# JM_HEALTH_TIMEOUT (secondes). COMPOSE_PROJECT_NAME est respecté (projet jm-smoke du test).
set -euo pipefail

# Sauvegardes et copies de .env : lisibles par debian seulement (données personnelles, secrets).
umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DRY_RUN=0

usage() {
  sed -n '2,/^set -euo/p' "${BASH_SOURCE[0]}" | sed -e '$d' -e 's/^# \{0,1\}//'
}

while [ "$#" -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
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

RELEASE_URL="${JM_RELEASE_URL:-https://api.github.com/repos/MasterKafey/jean-marius.fr/releases/latest}"
HEALTH_TIMEOUT="${JM_HEALTH_TIMEOUT:-300}"
ENV_FILE="$DIR/.env"
LOCK_FILE="$DIR/.deploy.lock"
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

# Valeur d'une clé de .env (dernière occurrence, guillemets retirés).
env_get() {
  local value
  value="$(grep -E "^$1=" "$ENV_FILE" | tail -n 1 | cut -d= -f2-)" || true
  value="${value%\"}"
  value="${value#\"}"
  printf '%s' "$value"
}

# Écrit KEY=VALUE dans .env de façon atomique (fichier temporaire puis mv), droits conservés.
env_set() {
  local tmp
  tmp="$(mktemp "$ENV_FILE.tmp.XXXXXX")"
  K="$1" V="$2" awk '
    index($0, ENVIRON["K"] "=") == 1 { if (!done) print ENVIRON["K"] "=" ENVIRON["V"]; done = 1; next }
    { print }
    END { if (!done) print ENVIRON["K"] "=" ENVIRON["V"] }
  ' "$ENV_FILE" > "$tmp"
  chmod --reference="$ENV_FILE" "$tmp" 2> /dev/null || true
  mv -f "$tmp" "$ENV_FILE"
}

compose() {
  local files=(-f "$DIR/compose.prod.yaml")
  if [ "$(env_get JM_LIVE)" = "1" ]; then
    files+=(-f "$DIR/compose.live.yaml")
  fi
  docker compose --project-directory "$DIR" --env-file "$ENV_FILE" "${files[@]}" "$@"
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

# 0 quand api et web sont healthy et que /api/health (base comprise) répond depuis web, par le
# réseau interne. Échec immédiat si un service est déclaré unhealthy par Docker : son HEALTHCHECK
# a déjà échoué plusieurs fois de suite, inutile de laisser la version cassée en ligne 5 minutes.
wait_healthy() {
  local deadline=$((SECONDS + HEALTH_TIMEOUT)) api web
  while :; do
    api="$(service_health api)"
    web="$(service_health web)"
    if [ "$api" = healthy ] && [ "$web" = healthy ] \
      && compose exec -T web wget -q -O /dev/null http://api:8080/api/health > /dev/null 2>&1; then
      log "Santé OK (api : $api, web : $web, /api/health : 200)."
      return 0
    fi
    if [ "$api" = unhealthy ] || [ "$web" = unhealthy ]; then
      log "Santé KO : api $api, web $web."
      return 1
    fi
    if [ "$SECONDS" -ge "$deadline" ]; then
      log "Santé KO après ${HEALTH_TIMEOUT} s : api $api, web $web."
      return 1
    fi
    sleep 5
  done
}

# --- 1. Verrou ---
exec 9> "$LOCK_FILE"
if ! flock -n 9; then
  log "Un déploiement est déjà en cours (verrou $LOCK_FILE) : sortie sans rien faire."
  exit 0
fi

[ "$DRY_RUN" = 1 ] && log "Mode --dry-run : rien ne sera tiré, écrit ni relancé."

# --- 2. Dernière release ---
release_json="$(curl -fsSL --max-time 30 -H 'Accept: application/vnd.github+json' "$RELEASE_URL")" \
  || die "lecture de la dernière release impossible ($RELEASE_URL)."
tag="$(printf '%s\n' "$release_json" \
  | sed -n 's/.*"tag_name"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -n 1)"
target="${tag#v}"
is_version "$target" || die "tag de release inattendu : '$tag' (attendu vX.Y.Z)."

current="$(env_get JM_VERSION)"
if [ -n "$current" ] && ! is_version "$current"; then
  die "JM_VERSION invalide dans .env : '$current'."
fi

if [ "$current" = "$target" ]; then
  log "Déjà à jour ($current) : rien à faire."
  exit 0
fi

# --- 3. Garde-fous ---
if [ -n "$current" ]; then
  if [ "${current%%.*}" != "${target%%.*}" ]; then
    log "REFUS : passage de version majeure $current -> $target. Déploiement manuel requis (README, « Production »)."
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

# --- 4. Mise à jour ---
if [ "${JM_SKIP_PULL:-0}" = 1 ]; then
  log "JM_SKIP_PULL=1 : images locales, pas de pull."
else
  log "Pull des images $target."
  JM_VERSION="$target" compose pull --quiet api web || die "pull des images $target impossible."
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

cp -p "$ENV_FILE" "$DIR/.env.bak-avant-$target"
env_set JM_VERSION "$target"
log "JM_VERSION=$target écrite (copie : .env.bak-avant-$target)."

rollback() {
  log "ÉCHEC : $1."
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

# --- 5. Santé ---
if ! wait_healthy; then
  rollback "contrôle de santé de $target en échec"
fi

log "Déploiement de $target terminé."
