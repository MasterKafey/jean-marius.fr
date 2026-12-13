#!/usr/bin/env bash
# Lance deploy-smoke.sh dans un conteneur Linux (docker:cli + bash, curl, flock), pour les postes
# sans flock (Windows, macOS). Le conteneur pilote le Docker de l'hôte par sa socket : mêmes
# images, même projet jm-smoke, même nettoyage. En CI (Linux), deploy-smoke.sh est lancé directement.
#
#   bash deploy/tests/deploy-smoke-in-docker.sh
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
if command -v cygpath > /dev/null 2>&1; then
  REPO="$(cygpath -m "$REPO")"
fi
IMAGE="docker:28.5.2-cli"

# MSYS_NO_PATHCONV : Git Bash ne doit pas réécrire les chemins Linux du conteneur.
MSYS_NO_PATHCONV=1 docker run --rm \
  -v /var/run/docker.sock:/var/run/docker.sock \
  -v "$REPO:/repo:ro" \
  -w /repo \
  "$IMAGE" \
  sh -c 'apk add --no-cache bash curl util-linux > /dev/null && exec bash deploy/tests/deploy-smoke.sh'
