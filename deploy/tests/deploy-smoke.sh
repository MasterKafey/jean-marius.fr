#!/usr/bin/env bash
# Smoke du déploiement de production, en local : construit les images prod, installe la stack de
# deploy/ dans un dossier temporaire (comme sur le serveur) et rejoue les scripts contre elle.
#
#   bash deploy/tests/deploy-smoke.sh            # Linux (CI) : flock, curl et bash requis
#   bash deploy/tests/deploy-smoke-in-docker.sh  # Windows, macOS : même smoke dans un conteneur
#
# Vérifications :
#   0. compose.prod.yaml + compose.live.yaml : configuration valide, aucun port publié ;
#   1. installation de 1.0.0 saine ;
#   2. passage de 1.0.0 à 1.0.1 : santé OK, JM_VERSION=1.0.1, sauvegarde et .env.bak ;
#   3. une image envoyée en 1.0.0 est encore servie en 1.0.1 ;
#   4. passage à 1.0.2 (HEALTHCHECK toujours en échec) : retour à 1.0.1, le site répond ;
#   5. deux exécutions simultanées : la seconde sort grâce au verrou ;
#   6. sans SITE_INDEXABLE, robots.txt contient « Disallow: / » ;
#   7. un saut de version majeure (2.0.0) est refusé ;
#   plus : même version (rien d'écrit), --dry-run, .deploy-state, version en échec non retentée
#   (.deploy-failed, --retry-failed), page d'accueil cassée (1.0.3) détectée, base conservée d'une
#   version à l'autre, --allow-major, reprise d'une exécution interrompue, adoption sans
#   .deploy-state, restauration du README sur base recréée, sauvegarde quotidienne, switch.sh
#   (--dry-run, annulation si le WordPress tourne encore, --to-new, --to-wordpress) contre un faux
#   WordPress (projet jm-smoke-wp), -p toujours passé (leurre COMPOSE_PROJECT_NAME), et .env
#   prioritaire sur l'environnement du shell (leurres DATABASE_URL et SITE_URL exportés).
#
# Isolation : projets Compose jm-smoke et jm-smoke-wp, images jm-smoke-*, dossier temporaire. Le
# réseau traefik est créé s'il manque, et supprimé à la fin seulement dans ce cas. Les stacks de
# dev et e2e, et les conteneurs archilan-*, ne sont jamais touchés. Nettoyage complet par trap.
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PROJECT=jm-smoke
WP_PROJECT=jm-smoke-wp
API_IMG=jm-smoke-api
WEB_IMG=jm-smoke-web
BUSYBOX=busybox:1.37.0

WORK="$(mktemp -d)"
STACK="$WORK/stack"
WP_DIR="$WORK/$WP_PROJECT"
RELEASE="$WORK/release.json"
OUT="$WORK/last-run.log"
CREATED_NET=0
BG_PID=""
STEP="préparation"

# Les scripts testés lisent ces variables ; JM_VERSION ne doit venir que de .env.
# JM_COMPOSE_PROJECT est la seule façon de changer leur projet : le leurre COMPOSE_PROJECT_NAME
# ne doit jamais être suivi (vérifié à la fin).
DECOY=jm-smoke-decoy
export JM_COMPOSE_PROJECT="$PROJECT"
export COMPOSE_PROJECT_NAME="$DECOY"
export JM_RELEASE_URL="file://$RELEASE"
export JM_SKIP_PULL=1
export JM_WORDPRESS_DIR="$WP_DIR"
unset JM_VERSION JM_HEALTH_TIMEOUT
# Leurres : variables de .env exportées dans le shell (comme DATABASE_URL au niveau du workflow
# de CI). Compose leur donnerait la priorité sur .env : les scripts doivent les ignorer (vérifié
# sur les conteneurs, après chaque script).
DECOY_DATABASE_URL='postgresql://decoy:decoy@localhost:5432/decoy?serverVersion=17'
DECOY_SITE_URL='https://decoy.invalid'
export DATABASE_URL="$DECOY_DATABASE_URL"
export SITE_URL="$DECOY_SITE_URL"

# Les appels du smoke lui-même à Compose ignorent aussi l'environnement : .env fait foi.
clean_env() {
  local keep=("PATH=$PATH") v
  for v in HOME DOCKER_HOST DOCKER_CONFIG DOCKER_CONTEXT DOCKER_CERT_PATH DOCKER_TLS_VERIFY; do
    if [ -n "${!v:-}" ]; then keep+=("$v=${!v}"); fi
  done
  env -i "${keep[@]}" "$@"
}

log() { printf '\n=== %s\n' "$*"; }
ok() { printf '  OK   %s\n' "$*"; }
fail() {
  printf '  ÉCHEC [%s] %s\n' "$STEP" "$*" >&2
  exit 1
}

compose() {
  clean_env docker compose -p "$PROJECT" --project-directory "$STACK" --env-file "$STACK/.env" \
    -f "$STACK/compose.prod.yaml" "$@"
}

cleanup() {
  local rc=$?
  set +e
  [ -n "$BG_PID" ] && kill "$BG_PID" 2> /dev/null
  if [ "$rc" -ne 0 ] && [ -f "$STACK/.env" ]; then
    echo "--- Diagnostic (étape : $STEP)" >&2
    [ -f "$OUT" ] && tail -n 40 "$OUT" >&2
    compose ps -a >&2
    compose logs --no-color --tail 40 >&2
  fi
  echo "--- Nettoyage"
  if [ -f "$STACK/.env" ]; then
    clean_env docker compose -p "$PROJECT" --project-directory "$STACK" --env-file "$STACK/.env" \
      -f "$STACK/compose.prod.yaml" -f "$STACK/compose.live.yaml" \
      down -v --remove-orphans > /dev/null 2>&1
    clean_env docker compose -p "$DECOY" --project-directory "$STACK" --env-file "$STACK/.env" \
      -f "$STACK/compose.prod.yaml" -f "$STACK/compose.live.yaml" \
      down -v --remove-orphans > /dev/null 2>&1
  fi
  if [ -f "$WP_DIR/compose.yaml" ]; then
    docker compose -p "$WP_PROJECT" -f "$WP_DIR/compose.yaml" down -v > /dev/null 2>&1
  fi
  for v in 1.0.0 1.0.1 1.0.2 1.0.3; do
    docker image rm "$API_IMG:$v" "$WEB_IMG:$v" > /dev/null 2>&1
  done
  if [ "$CREATED_NET" = 1 ]; then
    docker network rm traefik > /dev/null 2>&1
  fi
  rm -rf "$WORK"
  if [ "$rc" -eq 0 ]; then echo "Smoke du déploiement : tout est passé."; else echo "Smoke du déploiement : ÉCHEC." >&2; fi
}
trap cleanup EXIT

env_val() {
  grep -E "^$1=" "$STACK/.env" | tail -n 1 | cut -d= -f2- || true
}

set_env() {
  local tmp
  tmp="$(mktemp)"
  K="$1" V="$2" awk '
    index($0, ENVIRON["K"] "=") == 1 { if (!done) print ENVIRON["K"] "=" ENVIRON["V"]; done = 1; next }
    { print }
    END { if (!done) print ENVIRON["K"] "=" ENVIRON["V"] }
  ' "$STACK/.env" > "$tmp"
  cat "$tmp" > "$STACK/.env"
  rm -f "$tmp"
}

release() {
  printf '{\n  "url": "https://example.test/releases/1",\n  "tag_name": "v%s",\n  "name": "v%s"\n}\n' "$1" "$1" > "$RELEASE"
}

# Lance le script de déploiement de la stack ; sortie dans $OUT (et à l'écran). Renvoie son code.
deploy() {
  local rc=0
  "$STACK/jean-marius-deploy.sh" "$@" > "$OUT" 2>&1 || rc=$?
  sed 's/^/    | /' "$OUT"
  return "$rc"
}

health() {
  local cid
  cid="$(compose ps -q "$1" | head -n 1)"
  [ -n "$cid" ] || { printf 'absent'; return; }
  docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$cid"
}

image_of() {
  docker inspect -f '{{.Config.Image}}' "$(compose ps -q "$1" | head -n 1)"
}

in_web() {
  compose exec -T web "$@"
}

backups_count() {
  find "$STACK/backups" -maxdepth 1 -type f 2> /dev/null | wc -l | tr -d ' '
}

expect_version() {
  [ "$(env_val JM_VERSION)" = "$1" ] || fail "JM_VERSION attendue $1, lue '$(env_val JM_VERSION)'."
  ok "JM_VERSION=$1"
}

expect_running() {
  local v="$1"
  [ "$(health api)" = healthy ] || fail "api non healthy : $(health api)."
  [ "$(health web)" = healthy ] || fail "web non healthy : $(health web)."
  [ "$(image_of api)" = "$API_IMG:$v" ] || fail "api tourne sur $(image_of api), attendu $API_IMG:$v."
  [ "$(image_of web)" = "$WEB_IMG:$v" ] || fail "web tourne sur $(image_of web), attendu $WEB_IMG:$v."
  ok "api et web healthy, images $v"
  in_web wget -q -O - http://api:8080/api/health | grep -q '"ok"' || fail "/api/health KO depuis web."
  ok "/api/health répond depuis web"
  in_web wget -q -O /dev/null http://127.0.0.1:3000/ || fail "la page d'accueil ne répond pas."
  ok "la page d'accueil répond"
}

# Même image à chaque appel (dans le /tmp du conteneur api en place).
make_png() {
  # shellcheck disable=SC2016 # code PHP.
  compose exec -T api php -r '$i = imagecreatetruecolor(64, 48); imagefill($i, 0, 0, imagecolorallocate($i, 200, 80, 40)); imagepng($i, "/tmp/smoke.png");'
}

# La base a survécu : le jeton (table des jetons) est encore valide, et renvoyer la même image
# répond 200 « média existant » (ligne de la table des médias), et non 201.
expect_db_survived() {
  local code
  make_png
  code="$(compose exec -T api curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $token" \
    -F file=@/tmp/smoke.png http://127.0.0.1:8080/api/admin/media)"
  [ "$code" = 200 ] || fail "base perdue : renvoi de l'image en $code (attendu 200, média existant)."
  ok "base conservée : jeton valide et média de 1.0.0 retrouvé (200)"
}

expect_deployed() {
  grep -qx "deployed=$1" "$STACK/.deploy-state" 2> /dev/null \
    || fail ".deploy-state attendu deployed=$1, lu '$(cat "$STACK/.deploy-state" 2> /dev/null)'."
  ok ".deploy-state : deployed=$1"
}

expect_noindex() {
  in_web wget -q -O - http://127.0.0.1:3000/robots.txt | grep -q '^Disallow: /$' \
    || fail "robots.txt sans « Disallow: / »."
  ok "robots.txt : Disallow: /"
}

# Valeur d'une variable d'environnement du conteneur d'un service.
container_env() {
  docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' "$(compose ps -q "$1" | head -n 1)" \
    | grep -E "^$2=" | tail -n 1 | cut -d= -f2- || true
}

# Leurres DATABASE_URL et SITE_URL exportés ignorés : api et web tournent avec les valeurs de .env.
expect_env_from_file() {
  local svc got
  got="$(container_env api DATABASE_URL)"
  [ "$got" = "$(env_val DATABASE_URL)" ] || fail "api : DATABASE_URL '$got' au lieu de celle de .env."
  for svc in api web; do
    got="$(container_env "$svc" SITE_URL)"
    [ "$got" = "$(env_val SITE_URL)" ] || fail "$svc : SITE_URL '$got' au lieu de '$(env_val SITE_URL)' (.env)."
  done
  ok "DATABASE_URL et SITE_URL de .env (leurres du shell ignorés)"
}

# --- Préparation ---------------------------------------------------------------------------
for f in compose.prod.yaml compose.live.yaml .env.example jean-marius-deploy.sh jean-marius-backup.sh switch.sh; do
  [ -f "$REPO/deploy/$f" ] || fail "deploy/$f manquant."
done

log "Préparation : réseau traefik, images 1.0.0, 1.0.1 et 1.0.2 (cassée)"
if ! docker network inspect traefik > /dev/null 2>&1; then
  docker network create traefik > /dev/null
  CREATED_NET=1
  ok "réseau traefik créé (supprimé à la fin)"
else
  ok "réseau traefik existant (conservé)"
fi

docker build --quiet --target prod --tag "$API_IMG:1.0.0" "$REPO/api" > /dev/null
docker build --quiet --target prod --tag "$WEB_IMG:1.0.0" "$REPO/web" > /dev/null
docker tag "$API_IMG:1.0.0" "$API_IMG:1.0.1"
docker tag "$WEB_IMG:1.0.0" "$WEB_IMG:1.0.1"
mkdir -p "$WORK/broken"
printf 'FROM %s:1.0.1\nHEALTHCHECK --interval=2s --timeout=2s --start-period=1s --retries=2 CMD ["false"]\n' \
  "$API_IMG" > "$WORK/broken/Dockerfile"
docker build --quiet --tag "$API_IMG:1.0.2" "$WORK/broken" > /dev/null
docker tag "$WEB_IMG:1.0.1" "$WEB_IMG:1.0.2"
# 1.0.3 : front dont la page d'accueil répond 500, alors que /robots.txt (son HEALTHCHECK) et le
# relais vers l'API restent sains. Seule la vérification de la page d'accueil la détecte.
mkdir -p "$WORK/broken-home"
cat > "$WORK/broken-home/broken-home.cjs" <<'JS'
const http = require("http");
const emit = http.Server.prototype.emit;
http.Server.prototype.emit = function (event, req, res) {
  if (event === "request" && req.url === "/") {
    res.statusCode = 500;
    res.end("panne simulée de la page d'accueil");
    return true;
  }
  return emit.apply(this, arguments);
};
require("./server.js");
JS
# .cjs : le package.json de l'image est en "type": "module".
printf 'FROM %s:1.0.1\nCOPY broken-home.cjs /app/broken-home.cjs\nCMD ["node", "/app/broken-home.cjs"]\n' \
  "$WEB_IMG" > "$WORK/broken-home/Dockerfile"
docker build --quiet --tag "$WEB_IMG:1.0.3" "$WORK/broken-home" > /dev/null
docker tag "$API_IMG:1.0.1" "$API_IMG:1.0.3"
ok "images construites"

# Installation comme sur le serveur : fichiers de deploy/ copiés, .env tiré de .env.example.
mkdir -p "$STACK"
cp "$REPO/deploy/compose.prod.yaml" "$REPO/deploy/compose.live.yaml" "$REPO/deploy/jean-marius-deploy.sh" \
  "$REPO/deploy/jean-marius-backup.sh" "$REPO/deploy/switch.sh" "$STACK/"
chmod +x "$STACK"/*.sh
cp "$REPO/deploy/.env.example" "$STACK/.env"
set_env JM_IMAGE_API "$API_IMG"
set_env JM_IMAGE_WEB "$WEB_IMG"
set_env POSTGRES_PASSWORD smoke-db-not-a-secret
set_env DATABASE_URL 'postgresql://jeanmarius:smoke-db-not-a-secret@database:5432/jeanmarius?serverVersion=17&charset=utf8&connect_timeout=2'
set_env APP_SECRET smoke-app-secret-not-a-secret
set_env CONTACT_PROXY_SECRET smoke-proxy-not-a-secret
set_env MAILER_DSN 'null://null'

# --- 0. Configuration --------------------------------------------------------------------------
STEP="0. configuration"
log "$STEP"
config="$(clean_env docker compose --project-directory "$REPO/deploy" --env-file "$REPO/deploy/.env.example" \
  -f "$REPO/deploy/compose.prod.yaml" -f "$REPO/deploy/compose.live.yaml" config)"
ok "configuration prod + live valide (avec .env.example)"
if printf '%s\n' "$config" | grep -Eq '^\s+(ports|published):'; then fail "un port est publié."; fi
ok "aucun port publié"
[ "$(printf '%s\n' "$config" | grep -c 'traefik.http.routers.jm-preprod.rule')" = 1 ] \
  || fail "routeur jm-preprod défini plusieurs fois."
printf '%s\n' "$config" | grep -q 'traefik.http.routers.jm-preprod.middlewares: jm-to-apex' \
  || fail "jm-preprod ne redirige pas vers l'apex en live."
# shellcheck disable=SC2016 # « $$ » et « ${1} » littéraux (échappement de Compose, groupe Traefik).
printf '%s\n' "$config" | grep -q 'replacement: https://jean-marius.fr\$${1}' \
  || fail "remplacement de jm-to-apex inattendu."
ok "live : jm-preprod remplacé (pas dupliqué), redirection jm-to-apex"
if printf '%s\n' "$config" | grep -q 'routers.jean-marius\.'; then fail "routeur jean-marius (WordPress) réutilisé."; fi
ok "aucun routeur nommé jean-marius"

# --- 1. Installation de 1.0.0 --------------------------------------------------------------------
STEP="1. installation de 1.0.0"
log "$STEP"
release 1.0.0
deploy || fail "le déploiement de 1.0.0 a échoué."
expect_version 1.0.0
expect_running 1.0.0
expect_deployed 1.0.0
expect_env_from_file
for c in $(compose ps -q); do
  [ -z "$(docker port "$c")" ] || fail "un conteneur publie un port : $(docker port "$c")."
done
ok "aucun port publié sur l'hôte"

STEP="6. robots.txt sans SITE_INDEXABLE"
log "$STEP"
expect_noindex

# Image envoyée par l'API d'admin (compte agent, jeton personnel), comme le ferait l'agent.
STEP="3. préparation : envoi d'une image en 1.0.0"
log "$STEP"
printf '%s' 'smoke-password-not-a-secret' \
  | compose exec -T api php bin/console app:account:create agent@example.test agent --password-stdin > /dev/null
token="$(compose exec -T api php bin/console app:token:issue agent@example.test smoke | tail -n 1 | tr -d '\r')"
[ -n "$token" ] || fail "jeton non émis."
make_png
upload="$(compose exec -T api curl -fsS -H "Authorization: Bearer $token" \
  -F file=@/tmp/smoke.png http://127.0.0.1:8080/api/admin/media)" || fail "envoi de l'image refusé."
media_url="$(printf '%s' "$upload" | sed -n 's/.*"url":"\([^"]*\)".*/\1/p' | sed 's#\\/#/#g')"
[[ "$media_url" =~ ^/media/[a-f0-9]{32}\.png$ ]] || fail "réponse d'envoi inattendue : $upload"
in_web wget -q -O /dev/null "http://127.0.0.1:3000$media_url" || fail "image non servie en 1.0.0."
ok "image envoyée et servie : $media_url"

# --- Même version : rien n'est écrit -------------------------------------------------------------
STEP="même version"
log "$STEP"
env_sum="$(cksum < "$STACK/.env")"
n_backups="$(backups_count)"
deploy || fail "relance à version égale en échec."
grep -q 'Déjà à jour' "$OUT" || fail "message « Déjà à jour » absent."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail ".env modifié à version égale."
[ "$(backups_count)" = "$n_backups" ] || fail "sauvegarde créée à version égale."
ok "même version : sortie sans rien écrire"

STEP="--dry-run"
log "$STEP"
release 1.0.1
deploy --dry-run || fail "--dry-run en échec."
grep -q '\[dry-run\]' "$OUT" || fail "--dry-run n'annonce rien."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail "--dry-run a modifié .env."
[ "$(backups_count)" = "$n_backups" ] || fail "--dry-run a créé une sauvegarde."
[ "$(image_of api)" = "$API_IMG:1.0.0" ] || fail "--dry-run a relancé api."
ok "--dry-run : rien n'est écrit ni relancé"

# --- 2. 1.0.0 -> 1.0.1 ---------------------------------------------------------------------------
STEP="2. passage de 1.0.0 à 1.0.1"
log "$STEP"
deploy || fail "le déploiement de 1.0.1 a échoué."
expect_version 1.0.1
expect_running 1.0.1
expect_deployed 1.0.1
expect_env_from_file
dump="$(find "$STACK/backups" -name 'jm-*-avant-1.0.1.dump' -size +0 | head -n 1)"
[ -n "$dump" ] || fail "sauvegarde jm-<date>-avant-1.0.1.dump absente."
ok "sauvegarde : $(basename "$dump")"
grep -q '^JM_VERSION=1.0.0$' "$STACK/.env.bak-avant-1.0.1" || fail ".env.bak-avant-1.0.1 absent ou faux."
ok ".env.bak-avant-1.0.1 (JM_VERSION=1.0.0)"
expect_noindex

# --- 3. Image toujours servie --------------------------------------------------------------------
STEP="3. image de 1.0.0 servie en 1.0.1"
log "$STEP"
in_web wget -q -O /dev/null "http://127.0.0.1:3000$media_url" || fail "image perdue après la mise à jour."
ok "image servie : $media_url"
expect_db_survived

# --- 4 et 5. 1.0.2 cassée, avec une seconde exécution pendant la première ----------------------
STEP="5. deux exécutions simultanées"
log "$STEP"
release 1.0.2
n_backups="$(backups_count)"
JM_HEALTH_TIMEOUT=120 "$STACK/jean-marius-deploy.sh" > "$WORK/first.log" 2>&1 &
BG_PID=$!
for _ in $(seq 1 120); do
  grep -q 'Nouvelle version' "$WORK/first.log" && break
  kill -0 "$BG_PID" 2> /dev/null || break
  sleep 0.5
done
grep -q 'Nouvelle version' "$WORK/first.log" || fail "la première exécution n'a pas démarré."
deploy || fail "la seconde exécution sort en erreur."
grep -q 'déjà en cours' "$OUT" || fail "la seconde exécution n'a pas vu le verrou."
ok "la seconde exécution sort grâce au verrou (code 0)"

STEP="4. passage à 1.0.2 cassée"
log "$STEP"
first_rc=0
wait "$BG_PID" || first_rc=$?
BG_PID=""
sed 's/^/    | /' "$WORK/first.log"
[ "$first_rc" -ne 0 ] || fail "le déploiement cassé sort en succès."
ok "le déploiement de 1.0.2 sort en erreur ($first_rc) : systemd le montre en échec"
grep -q 'Retour arrière réussi' "$WORK/first.log" || fail "retour arrière non annoncé."
grep -q 'Base NON restaurée' "$WORK/first.log" || fail "chemin de la sauvegarde non journalisé."
[ "$(backups_count)" = "$((n_backups + 1))" ] || fail "sauvegarde d'avant 1.0.2 absente."
ok "sauvegarde d'avant 1.0.2 gardée"
expect_version 1.0.1
expect_running 1.0.1
in_web wget -q -O /dev/null "http://127.0.0.1:3000$media_url" || fail "image perdue après le retour."
ok "image toujours servie"
expect_deployed 1.0.1
grep -qx '1.0.2' "$STACK/.deploy-failed" 2> /dev/null || fail ".deploy-failed ne note pas 1.0.2."
ok ".deploy-failed : 1.0.2"

STEP="4b. version en échec non retentée"
log "$STEP"
env_sum="$(cksum < "$STACK/.env")"
n_backups="$(backups_count)"
deploy || fail "le passage suivant doit sortir en 0."
grep -q 'IGNORÉE' "$OUT" || fail "1.0.2 n'est pas ignorée."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail ".env modifié : 1.0.2 retentée."
[ "$(backups_count)" = "$n_backups" ] || fail "nouvelle sauvegarde : 1.0.2 retentée."
[ "$(image_of api)" = "$API_IMG:1.0.1" ] || fail "api relancée : 1.0.2 retentée."
ok "1.0.2 ignorée au passage suivant : pas de sauvegarde, .env inchangé"
deploy --retry-failed --dry-run || fail "--retry-failed --dry-run en échec."
grep -q '\[dry-run\] tirerait les images 1.0.2' "$OUT" || fail "--retry-failed ne retente pas 1.0.2."
ok "--retry-failed retenterait 1.0.2"

STEP="4c. page d'accueil cassée (1.0.3)"
log "$STEP"
release 1.0.3
first_rc=0
JM_HEALTH_TIMEOUT=30 "$STACK/jean-marius-deploy.sh" > "$OUT" 2>&1 || first_rc=$?
sed 's/^/    | /' "$OUT"
[ "$first_rc" -ne 0 ] || fail "1.0.3, page d'accueil cassée, sort en succès."
grep -q "api healthy, web healthy, /api/health OK, page d'accueil KO" "$OUT" \
  || fail "l'échec ne vient pas de la seule page d'accueil."
ok "1.0.3 : robots.txt et /api/health sains, page d'accueil KO -> retour arrière ($first_rc)"
grep -qx '1.0.3' "$STACK/.deploy-failed" || fail ".deploy-failed ne note pas 1.0.3."
expect_version 1.0.1
expect_running 1.0.1
expect_deployed 1.0.1

# --- 7. Version majeure ---------------------------------------------------------------------------
STEP="7. saut de version majeure"
log "$STEP"
release 2.0.0
env_sum="$(cksum < "$STACK/.env")"
n_backups="$(backups_count)"
deploy || fail "le refus d'une majeure doit sortir en 0."
grep -q 'REFUS' "$OUT" || fail "refus non journalisé."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail ".env modifié malgré le refus."
[ "$(backups_count)" = "$n_backups" ] || fail "sauvegarde créée malgré le refus."
expect_version 1.0.1
ok "2.0.0 refusée, rien n'a changé"
deploy --allow-major --dry-run || fail "--allow-major --dry-run en échec."
grep -q '\[dry-run\] tirerait les images 2.0.0' "$OUT" || fail "--allow-major ne lève pas le refus."
ok "--allow-major déploierait 2.0.0"

# --- Exécution interrompue : JM_VERSION écrite, santé jamais confirmée ------------------------------
STEP="reprise d'une exécution interrompue"
log "$STEP"
# Comme un passage tué après l'écriture de JM_VERSION et la relance : .env et conteneurs en
# 1.0.0, .deploy-state toujours en 1.0.1.
set_env JM_VERSION 1.0.0
compose up -d --quiet-pull api web > /dev/null 2>&1 || fail "relance en 1.0.0 impossible."
[ "$(image_of api)" = "$API_IMG:1.0.0" ] || fail "simulation : api devrait tourner en 1.0.0."
release 1.0.1
deploy || fail "la reprise a échoué."
grep -q 'REPRISE : exécution interrompue' "$OUT" || fail "reprise non journalisée."
grep -q 'Déjà à jour (1.0.1)' "$OUT" || fail "la suite normale n'a pas eu lieu."
expect_version 1.0.1
expect_running 1.0.1
expect_deployed 1.0.1

STEP="adoption sans .deploy-state"
log "$STEP"
rm -f "$STACK/.deploy-state"
deploy || fail "l'adoption a échoué."
grep -q 'est adoptée' "$OUT" || fail "adoption non journalisée."
expect_deployed 1.0.1
expect_version 1.0.1

# --- Restauration (procédure du README) --------------------------------------------------------------
STEP="restauration sur base recréée"
log "$STEP"
db_sql() {
  # shellcheck disable=SC2016 # variables lues dans le conteneur de la base.
  compose exec -T database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1 -tAc "$0"' "$1"
}
# Table laissée par une « migration annulée » : elle doit disparaître avec la base recréée.
db_sql 'CREATE TABLE jm_smoke_migration (id int)' > /dev/null
compose stop api web > /dev/null 2>&1
# Même commande que README, « Production > Restaurer une sauvegarde », étape 2.
# shellcheck disable=SC2016 # variables lues dans le conteneur de la base.
compose exec -T database sh -c 'dropdb -U "$POSTGRES_USER" --force "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB" && pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --exit-on-error' < "$dump" \
  || fail "restauration de $(basename "$dump") en échec."
[ -z "$(db_sql "SELECT to_regclass('public.jm_smoke_migration')")" ] || fail "la table de la migration annulée est restée."
ok "base recréée puis restaurée depuis $(basename "$dump") : table de la migration annulée disparue"
compose start api web > /dev/null 2>&1
for _ in $(seq 1 60); do
  [ "$(health api)" = healthy ] && [ "$(health web)" = healthy ] && break
  sleep 2
done
expect_running 1.0.1
expect_db_survived
deploy || fail "passage du timer après la restauration en échec."
grep -q 'Déjà à jour (1.0.1)' "$OUT" || fail "le timer ne voit pas la stack à jour après la restauration."
ok "le timer suivant ne change rien"

# --- Sauvegarde quotidienne -----------------------------------------------------------------------
STEP="sauvegarde quotidienne"
log "$STEP"
"$STACK/jean-marius-backup.sh" | sed 's/^/    | /'
find "$STACK/backups" -name 'jm-*-quotidien.dump' -size +0 | grep -q . || fail "dump quotidien absent."
find "$STACK/backups" -name 'jm-*-media.tar.gz' -size +0 | grep -q . || fail "archive des images absente."
ok "dump quotidien et archive des images créés"

# --- Bascule -----------------------------------------------------------------------------------------
STEP="bascule : --to-new --dry-run"
log "$STEP"
mkdir -p "$WP_DIR"
printf 'services:\n  wordpress:\n    image: %s\n    command: ["sleep", "86400"]\n' "$BUSYBOX" > "$WP_DIR/compose.yaml"
docker compose -p "$WP_PROJECT" -f "$WP_DIR/compose.yaml" up -d --quiet-pull > /dev/null 2>&1
wp_state() {
  docker inspect -f '{{.State.Status}}' "$(docker compose -p "$WP_PROJECT" -f "$WP_DIR/compose.yaml" ps -aq wordpress)"
}
[ "$(wp_state)" = running ] || fail "faux WordPress non démarré."
env_sum="$(cksum < "$STACK/.env")"
"$STACK/switch.sh" --to-new --dry-run > "$OUT" 2>&1 || fail "switch.sh --to-new --dry-run en échec."
sed 's/^/    | /' "$OUT"
grep -q "\[dry-run\] docker compose stop (WordPress, dans $WP_DIR)" "$OUT" || fail "l'arrêt du WordPress n'est pas annoncé."
grep -q '\[dry-run\] .env : JM_LIVE=1' "$OUT" || fail "JM_LIVE=1 non annoncé."
grep -q '\[dry-run\] .env : SITE_URL=https://jean-marius.fr' "$OUT" || fail "SITE_URL non annoncée."
grep -q '\[dry-run\] .env : SITE_INDEXABLE=true' "$OUT" || fail "SITE_INDEXABLE non annoncée."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail "--dry-run a modifié .env."
[ "$(wp_state)" = running ] || fail "--dry-run a arrêté le WordPress."
ok "--dry-run : arrêt du WordPress et .env annoncés, rien n'a changé"

STEP="bascule : projet du WordPress mal nommé"
log "$STEP"
# docker compose stop vise un projet sans conteneur : le WordPress tourne encore. switch.sh doit
# le voir par le dossier d'origine et annuler la bascule.
rc=0
JM_WORDPRESS_PROJECT=jm-smoke-wp-mauvais-nom "$STACK/switch.sh" --to-new > "$OUT" 2>&1 || rc=$?
sed 's/^/    | /' "$OUT"
[ "$rc" -ne 0 ] || fail "bascule menée alors que le WordPress tourne encore."
grep -q 'tourne encore après l.arrêt' "$OUT" || fail "cause de l'annulation non journalisée."
[ "$(wp_state)" = running ] || fail "le WordPress devrait toujours tourner."
[ "$(cksum < "$STACK/.env")" = "$env_sum" ] || fail ".env modifié malgré l'annulation."
ok "WordPress encore en marche après l'arrêt : bascule annulée, .env intact"

STEP="bascule : --to-new"
log "$STEP"
"$STACK/switch.sh" --to-new > "$OUT" 2>&1 || { sed 's/^/    | /' "$OUT"; fail "switch.sh --to-new en échec."; }
sed 's/^/    | /' "$OUT"
[ "$(wp_state)" = exited ] || fail "le WordPress tourne encore : $(wp_state)."
ok "WordPress arrêté (conteneur conservé)"
if ! { [ "$(env_val JM_LIVE)" = 1 ] && [ "$(env_val SITE_URL)" = https://jean-marius.fr ] \
  && [ "$(env_val SITE_INDEXABLE)" = true ]; }; then
  fail ".env inattendu après --to-new."
fi
ok ".env : JM_LIVE=1, SITE_URL=https://jean-marius.fr, SITE_INDEXABLE=true"
labels="$(docker inspect -f '{{json .Config.Labels}}' "$(compose ps -q web)")"
# shellcheck disable=SC2016 # accents graves littéraux de la règle Traefik.
printf '%s' "$labels" | grep -q '"traefik.http.routers.jm-web.rule":"Host(`jean-marius.fr`)"' || fail "routeur jm-web absent."
printf '%s' "$labels" | grep -q '"traefik.http.routers.jm-preprod.middlewares":"jm-to-apex"' || fail "jm-preprod ne redirige pas."
printf '%s' "$labels" | grep -q '"traefik.http.routers.jm-www.middlewares":"jm-to-apex"' || fail "jm-www ne redirige pas."
# shellcheck disable=SC2016 # « ${1} » littéral : groupe de la regex, pour Traefik.
printf '%s' "$labels" | grep -q '"traefik.http.middlewares.jm-to-apex.redirectregex.replacement":"https://jean-marius.fr${1}"' \
  || fail "remplacement de jm-to-apex faux sur le conteneur."
ok "web : routeurs jm-web, jm-www et jm-preprod (-> apex, chemin conservé)"
if in_web wget -q -O - http://127.0.0.1:3000/robots.txt | grep -q '^Disallow: /$'; then fail "robots.txt ferme encore le site."; fi
ok "robots.txt ouvert aux moteurs"
if [ "$(health api)" != healthy ] || [ "$(health web)" != healthy ]; then
  fail "stack non saine après la bascule."
fi
ok "api et web healthy"
expect_env_from_file

STEP="bascule : --to-wordpress"
log "$STEP"
"$STACK/switch.sh" --to-wordpress > "$OUT" 2>&1 || { sed 's/^/    | /' "$OUT"; fail "switch.sh --to-wordpress en échec."; }
sed 's/^/    | /' "$OUT"
[ "$(wp_state)" = running ] || fail "le WordPress n'est pas redémarré."
ok "WordPress redémarré"
if ! { [ "$(env_val JM_LIVE)" = 0 ] && [ "$(env_val SITE_URL)" = https://preprod.jean-marius.fr ] \
  && ! grep -q '^SITE_INDEXABLE=' "$STACK/.env"; }; then
  fail ".env inattendu après --to-wordpress."
fi
ok ".env : JM_LIVE=0, SITE_URL de préproduction, SITE_INDEXABLE retirée"
labels="$(docker inspect -f '{{json .Config.Labels}}' "$(compose ps -q web)")"
if printf '%s' "$labels" | grep -q 'routers.jm-web\.'; then fail "le routeur jm-web est resté."; fi
if printf '%s' "$labels" | grep -q 'jm-to-apex'; then fail "la redirection vers l'apex est restée."; fi
ok "web : seul le routeur jm-preprod reste"
expect_noindex
expect_env_from_file

# --- Projet Compose ------------------------------------------------------------------------------------
STEP="projet compose explicite"
log "$STEP"
[ -z "$(docker ps -aq --filter "label=com.docker.compose.project=$DECOY")" ] \
  || fail "un script a suivi COMPOSE_PROJECT_NAME ($DECOY) au lieu de -p."
ok "aucun conteneur dans le projet leurre $DECOY : -p est toujours passé"

STEP="environnement du shell ignoré"
log "$STEP"
if [ "$DATABASE_URL" != "$DECOY_DATABASE_URL" ] || [ "$SITE_URL" != "$DECOY_SITE_URL" ]; then
  fail "les leurres DATABASE_URL et SITE_URL ne sont plus exportés : test sans effet."
fi
for c in $(docker ps -aq --filter "label=com.docker.compose.project=$PROJECT"); do
  if docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' "$c" | grep -qF -e "$DECOY_DATABASE_URL" -e "$DECOY_SITE_URL"; then
    fail "le conteneur $c a reçu un leurre du shell au lieu de la valeur de .env."
  fi
done
ok "aucun conteneur de $PROJECT n'a reçu les leurres DATABASE_URL ou SITE_URL exportés"
