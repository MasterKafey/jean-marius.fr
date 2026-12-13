#!/usr/bin/env bash
# Sauvegarde quotidienne de jean-marius.fr (crontab.txt, 03:30) :
# - la base, en pg_dump -Fc : backups/jm-<date>-quotidien.dump ;
# - les images envoyées (volume jm-media) : backups/jm-<date>-media.tar.gz ;
# - purge des sauvegardes de plus de 14 jours (quotidiennes et « avant-<version> » du déploiement).
#
#   jean-marius-backup.sh [--dir DOSSIER]
#
# Restauration : voir README, « Production > Restaurer une sauvegarde ».
set -euo pipefail

umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RETENTION_DAYS="${JM_BACKUP_RETENTION_DAYS:-14}"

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

compose() {
  docker compose --project-directory "$DIR" --env-file "$DIR/.env" -f "$DIR/compose.prod.yaml" "$@"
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

# -mtime +N : modifié il y a plus de N jours pleins. Seuls nos fichiers jm-* sont visés.
find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'jm-*.dump' -o -name 'jm-*.tar.gz' \) \
  -mtime "+$((RETENTION_DAYS - 1))" -print -delete \
  | while read -r old; do log "Purgé : $old."; done
