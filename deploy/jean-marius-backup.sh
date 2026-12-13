#!/usr/bin/env bash
# Sauvegarde quotidienne de jean-marius.fr (crontab.txt, 03:30) :
# - la base, en pg_dump -Fc : backups/jm-<date>-quotidien.dump ;
# - les images envoyées (volume jm-media) : backups/jm-<date>-media.tar.gz ;
# - purge au-delà de 14 jours : sauvegardes (quotidiennes et « avant-<version> »), restes *.part,
#   copies .env.bak-avant-* et fichiers temporaires .env.tmp.*.
#
#   jean-marius-backup.sh [--dir DOSSIER]
#
# Restauration : voir README, « Production > Restaurer une sauvegarde ».
set -euo pipefail

umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RETENTION_DAYS="${JM_BACKUP_RETENTION_DAYS:-14}"
# Toujours jean-marius-v2, quel que soit COMPOSE_PROJECT_NAME ; JM_COMPOSE_PROJECT pour les tests.
PROJECT="${JM_COMPOSE_PROJECT:-jean-marius-v2}"

while [ "$#" -gt 0 ]; do
  case "$1" in
    --dir)
      [ "$#" -ge 2 ] || { echo "--dir attend un dossier" >&2; exit 2; }
      DIR="$2"
      shift
      ;;
    *) echo "Option inconnue : $1" >&2; exit 2 ;;
  esac
  shift
done

log() {
  printf '%s [jean-marius-backup] %s\n' "$(date '+%Y-%m-%dT%H:%M:%S%z')" "$*"
}

# Lance une commande sous un environnement vidé, pour que .env fasse foi : l'interpolation de
# Compose donne la priorité à toute variable de l'environnement (shell, cron) sur --env-file.
# Restent PATH, HOME (configuration et greffons de docker) et les DOCKER_* de connexion.
docker_clean() {
  local keep=("PATH=$PATH") v
  for v in HOME DOCKER_HOST DOCKER_CONFIG DOCKER_CONTEXT DOCKER_CERT_PATH DOCKER_TLS_VERIFY; do
    if [ -n "${!v:-}" ]; then keep+=("$v=${!v}"); fi
  done
  env -i "${keep[@]}" "$@"
}

compose() {
  docker_clean docker compose -p "$PROJECT" --project-directory "$DIR" --env-file "$DIR/.env" -f "$DIR/compose.prod.yaml" "$@"
}

BACKUP_DIR="$DIR/backups"
mkdir -p "$BACKUP_DIR"
stamp="$(date '+%Y%m%d-%H%M%S')"

dump="$BACKUP_DIR/jm-$stamp-quotidien.dump"
# shellcheck disable=SC2016
if ! compose exec -T database sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$dump.part"; then
  rm -f "$dump.part"
  log "ERREUR : sauvegarde de la base impossible."
  exit 1
fi
mv -f "$dump.part" "$dump"
log "Base sauvegardée : $dump."

media="$BACKUP_DIR/jm-$stamp-media.tar.gz"
if ! compose exec -T api tar -C /app/var -czf - media > "$media.part"; then
  rm -f "$media.part"
  log "ERREUR : sauvegarde des images impossible."
  exit 1
fi
mv -f "$media.part" "$media"
log "Images sauvegardées : $media."

# -mtime +N : modifié il y a plus de N jours pleins. Seuls nos fichiers sont visés, motifs exacts,
# sans descendre dans les sous-dossiers :
# - backups/ : sauvegardes jm-*.dump et jm-*.tar.gz, et restes jm-*.part d'une sauvegarde tuée ;
# - dossier de la stack : copies .env.bak-avant-* (déploiements et bascules) et restes .env.tmp.*.
age="+$((RETENTION_DAYS - 1))"
{
  find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name 'jm-*.dump' -o -name 'jm-*.tar.gz' -o -name 'jm-*.part' \) -mtime "$age" -print -delete
  find "$DIR" -maxdepth 1 -type f \
    \( -name '.env.bak-avant-*' -o -name '.env.tmp.*' \) -mtime "$age" -print -delete
} | while read -r old; do log "Purgé : $old."; done
