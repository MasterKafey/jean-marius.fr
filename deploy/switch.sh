#!/usr/bin/env bash
# Bascule de jean-marius.fr entre le WordPress et le nouveau site.
#
#   switch.sh --to-new [--dry-run] [--dir DOSSIER]
#   switch.sh --to-wordpress [--dry-run] [--dir DOSSIER]
#
# --to-new :
#   1. docker compose stop sur le WordPress (libère le routeur jean-marius ; volumes intacts) ;
#      si un de ses conteneurs tourne encore ensuite, le WordPress est relancé et tout s'arrête ;
#   2. .env : JM_LIVE=1, SITE_URL=https://jean-marius.fr, SITE_INDEXABLE=true ;
#   3. relance api et web avec compose.live.yaml (routeurs jm-web, jm-www et jm-preprod -> apex).
#   En cas d'échec : .env restauré, stack remise en préproduction (web arrêté si elle ne repart
#   pas, pour retirer jm-web), WordPress redémarré.
#
# --to-wordpress (retour arrière) :
#   1. .env : JM_LIVE=0, SITE_URL de préproduction, SITE_INDEXABLE retirée ;
#   2. relance api et web sans compose.live.yaml (le routeur jm-web disparaît) ;
#   3. docker compose start sur le WordPress, en dernier.
#
# api est relancée avec web : elle lit aussi SITE_URL (lien vers l'admin dans les e-mails).
# Dans le dossier du WordPress (JM_WORDPRESS_DIR), seuls « docker compose stop », « start » et
# « ps » (lecture) sont lancés : rien n'y est jamais modifié.
#
# Projet Compose du nouveau site : toujours jean-marius-v2 (-p), quel que soit
# COMPOSE_PROJECT_NAME. Variable de test : JM_COMPOSE_PROJECT (projet jm-smoke).
set -euo pipefail

umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WP_DIR="${JM_WORDPRESS_DIR:-/home/debian/docker/Websites/jean-marius.fr}"
PREPROD_URL="${JM_PREPROD_URL:-https://preprod.jean-marius.fr}"
LIVE_URL="https://jean-marius.fr"
HEALTH_TIMEOUT="${JM_HEALTH_TIMEOUT:-300}"
PROJECT="${JM_COMPOSE_PROJECT:-jean-marius-v2}"
DRY_RUN=0
ACTION=""

usage() {
  sed -n '2,/^set -euo/p' "${BASH_SOURCE[0]}" | sed -e '$d' -e 's/^# \{0,1\}//'
}

while [ "$#" -gt 0 ]; do
  case "$1" in
    --to-new) ACTION=new ;;
    --to-wordpress) ACTION=wordpress ;;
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
[ -n "$ACTION" ] || { usage >&2; exit 2; }

ENV_FILE="$DIR/.env"
unset JM_VERSION

log() {
  printf '%s [jean-marius-switch] %s\n' "$(date '+%Y-%m-%dT%H:%M:%S%z')" "$*"
}

die() {
  log "ERREUR : $*"
  exit 1
}

[ -f "$ENV_FILE" ] || die "$ENV_FILE introuvable."
[ -f "$WP_DIR/compose.yml" ] || [ -f "$WP_DIR/compose.yaml" ] \
  || [ -f "$WP_DIR/docker-compose.yml" ] || [ -f "$WP_DIR/docker-compose.yaml" ] \
  || die "aucun fichier compose dans $WP_DIR (JM_WORDPRESS_DIR)."

# Même verrou que le déploiement : pas de bascule pendant une mise à jour.
exec 9> "$DIR/.deploy.lock"
flock -n 9 || die "un déploiement est en cours (verrou $DIR/.deploy.lock) : réessayer plus tard."

env_get() {
  local value
  value="$(grep -E "^$1=" "$ENV_FILE" | tail -n 1 | cut -d= -f2-)" || true
  value="${value%\"}"
  value="${value#\"}"
  printf '%s' "$value"
}

# Écrit KEY=VALUE (ou retire KEY si VALUE vaut __UNSET__), de façon atomique.
env_set() {
  local tmp
  if [ "$DRY_RUN" = 1 ]; then
    if [ "$2" = __UNSET__ ]; then log "[dry-run] .env : $1 retirée"; else log "[dry-run] .env : $1=$2"; fi
    return 0
  fi
  tmp="$(mktemp "$ENV_FILE.tmp.XXXXXX")"
  K="$1" V="$2" awk '
    index($0, ENVIRON["K"] "=") == 1 {
      if (!done && ENVIRON["V"] != "__UNSET__") print ENVIRON["K"] "=" ENVIRON["V"]
      done = 1
      next
    }
    { print }
    END { if (!done && ENVIRON["V"] != "__UNSET__") print ENVIRON["K"] "=" ENVIRON["V"] }
  ' "$ENV_FILE" > "$tmp"
  chmod --reference="$ENV_FILE" "$tmp" 2> /dev/null || true
  mv -f "$tmp" "$ENV_FILE"
  if [ "$2" = __UNSET__ ]; then log ".env : $1 retirée."; else log ".env : $1=$2."; fi
}

# Lance une commande sous un environnement vidé, pour que .env fasse foi : l'interpolation de
# Compose donne la priorité à toute variable de l'environnement (shell) sur --env-file, si bien
# qu'un SITE_URL exporté remplacerait celui que la bascule vient d'écrire. Restent PATH, HOME
# (configuration et greffons de docker) et les DOCKER_* de connexion s'ils sont définis.
docker_clean() {
  local keep=("PATH=$PATH") v
  for v in HOME DOCKER_HOST DOCKER_CONFIG DOCKER_CONTEXT DOCKER_CERT_PATH DOCKER_TLS_VERIFY; do
    if [ -n "${!v:-}" ]; then keep+=("$v=${!v}"); fi
  done
  env -i "${keep[@]}" "$@"
}

# Stack du nouveau site, environnement vidé ; $1 = 1 pour ajouter compose.live.yaml.
compose_new() {
  local files=(-f "$DIR/compose.prod.yaml")
  if [ "$1" = 1 ]; then files+=(-f "$DIR/compose.live.yaml"); fi
  shift
  docker_clean docker compose -p "$PROJECT" --project-directory "$DIR" --env-file "$ENV_FILE" \
    "${files[@]}" "$@"
}

# Remet la copie de .env de façon atomique.
restore_env() {
  local tmp
  tmp="$(mktemp "$ENV_FILE.tmp.XXXXXX")"
  cp "$backup" "$tmp"
  chmod 600 "$tmp"
  mv -f "$tmp" "$ENV_FILE"
  log ".env restauré depuis $backup."
}

run_new() {
  if [ "$DRY_RUN" = 1 ]; then
    log "[dry-run] docker compose (live=$1) ${*:2}"
    return 0
  fi
  compose_new "$@"
}

# WordPress : stop ou start uniquement, depuis son dossier (projet nommé d'après le dossier).
wordpress() {
  case "$1" in
    stop | start) ;;
    *) die "action WordPress interdite : $1" ;;
  esac
  if [ "$DRY_RUN" = 1 ]; then
    log "[dry-run] docker compose $1 (WordPress, dans $WP_DIR)"
    return 0
  fi
  log "WordPress : docker compose $1 (dans $WP_DIR)."
  wp_compose "$1"
}

# Sans les COMPOSE_* hérités (COMPOSE_PROJECT_NAME de notre stack, par exemple) : le projet
# visé est celui du dossier du WordPress (jean-mariusfr pour Compose v2), celui que fixe son
# propre .env, ou JM_WORDPRESS_PROJECT s'il est donné (par exemple jeanmariusfr, nom d'un projet
# créé par l'ancien docker-compose v1 : voir le README, vérifications avant la bascule).
wp_compose() {
  local project=()
  if [ -n "${JM_WORDPRESS_PROJECT:-}" ]; then project=(-p "$JM_WORDPRESS_PROJECT"); fi
  (cd "$WP_DIR" && env -u COMPOSE_PROJECT_NAME -u COMPOSE_FILE -u COMPOSE_PROFILES \
    -u COMPOSE_ENV_FILES docker compose "${project[@]}" "$@")
}

# Conteneurs du WordPress en marche ou en redémarrage (lecture seule), cherchés de deux façons :
# par son projet compose, et par le dossier d'origine (label posé par Compose v1 comme v2), qui
# les retrouve même si le nom du projet n'est pas celui qu'on croit. Code non nul si la lecture
# échoue : l'appelant ne doit pas conclure « rien ne tourne ».
wordpress_running() {
  local by_project by_dir status
  by_project="$(wp_compose ps -q --status running --status restarting)" || return 1
  by_dir=""
  for status in running restarting; do
    by_dir+="$(docker ps -q --filter "label=com.docker.compose.project.working_dir=$WP_DIR" \
      --filter "status=$status")" || return 1
  done
  printf '%s%s' "$by_project" "$by_dir"
}

# web healthy (HEALTHCHECK de l'image) ; api healthy est garanti par depends_on.
wait_web() {
  local deadline=$((SECONDS + HEALTH_TIMEOUT)) cid state
  [ "$DRY_RUN" = 1 ] && return 0
  while :; do
    cid="$(compose_new "$1" ps -q web 2> /dev/null | head -n 1)"
    state="$([ -n "$cid" ] && docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid" 2> /dev/null || printf 'absent')"
    if [ "$state" = healthy ]; then
      log "web healthy."
      return 0
    fi
    if [ "$state" = unhealthy ] || [ "$SECONDS" -ge "$deadline" ]; then
      log "web non sain : $state."
      return 1
    fi
    sleep 3
  done
}

[ -n "$(env_get JM_VERSION)" ] || die "JM_VERSION vide : installer la stack avant de basculer."
[ "$DRY_RUN" = 1 ] && log "Mode --dry-run : rien ne sera arrêté, écrit ni relancé."

backup="$DIR/.env.bak-avant-switch-$(date '+%Y%m%d-%H%M%S')"
if [ "$DRY_RUN" = 1 ]; then
  log "[dry-run] copierait .env en $backup"
else
  # Sans -p : la copie prend la date du jour, sinon la purge à 14 jours la supprimerait trop tôt.
  cp "$ENV_FILE" "$backup"
  chmod 600 "$backup"
  log "Copie de .env : $backup."
fi

if [ "$ACTION" = new ]; then
  log "Bascule vers le nouveau site."
  wordpress stop || { wordpress start || true; die "arrêt du WordPress impossible : WordPress relancé, rien d'autre n'a changé."; }
  # Un conteneur encore en marche (politique de redémarrage, conteneur hors compose…) garderait
  # le routeur jean-marius sur l'apex, en concurrence avec jm-web.
  if [ "$DRY_RUN" != 1 ]; then
    if ! still_running="$(wordpress_running)"; then
      wordpress start || true
      die "état du WordPress illisible après l'arrêt : bascule annulée, WordPress relancé."
    fi
    if [ -n "$still_running" ]; then
      wordpress start || true
      die "un conteneur du WordPress tourne encore après l'arrêt : bascule annulée, WordPress relancé."
    fi
  fi
  env_set JM_LIVE 1
  env_set SITE_URL "$LIVE_URL"
  env_set SITE_INDEXABLE true
  if run_new 1 up -d api web && wait_web 1; then
    log "Bascule terminée : jean-marius.fr est servi par le nouveau site."
    exit 0
  fi
  log "ÉCHEC de la bascule : retour au WordPress."
  restore_env
  if ! compose_new 0 up -d api web; then
    # Le routeur jm-web ne doit pas rester en concurrence avec celui du WordPress.
    log "Relance en préproduction en échec : arrêt de web pour retirer ses routeurs."
    compose_new 0 stop web || true
  fi
  wordpress start || log "Redémarrage du WordPress en échec : intervention manuelle immédiate."
  exit 1
fi

log "Retour au WordPress."
env_set JM_LIVE 0
env_set SITE_URL "$PREPROD_URL"
env_set SITE_INDEXABLE __UNSET__
if ! run_new 0 up -d api web; then
  # Le routeur jm-web ne doit pas rester en concurrence avec celui du WordPress.
  log "Relance en préproduction en échec : arrêt de web pour retirer ses routeurs."
  compose_new 0 stop web || true
fi
wordpress start || die "redémarrage du WordPress impossible : intervention manuelle immédiate."
log "Retour terminé : jean-marius.fr est rendu au WordPress, le nouveau site est en préproduction."
