# syntax=docker/dockerfile:1
# Image de base épinglée par digest (tag dunglas/frankenphp:1-php8.4 du 2026-12-13 : FrankenPHP 1.14.1,
# PHP 8.4.28, Debian 13). Pas d'apt-get upgrade : on monte le digest pour prendre les correctifs (Trivy).
FROM dunglas/frankenphp:1-php8.4@sha256:055ee96d7d3dc72e7017bdb0e538bb8f979420e166343528b11af6c53183dd2f AS base

WORKDIR /app

# gd et exif : chaque image envoyée est réencodée (orientation EXIF appliquée, métadonnées supprimées).
RUN install-php-extensions pdo_pgsql intl opcache zip gd exif

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Envoi d'images : l'API refuse au-dessus de 5 Mo avec un message en français. PHP doit donc laisser
# passer un peu plus (6 Mo, corps de 8 Mo) pour que le contrôle de l'application voie le fichier ;
# au-delà, l'API répond quand même « 5 Mo maximum. » (voir UploadMediaController).
#
# L'image n'a pas de php.ini : sans les trois lignes display/log, l'avertissement de démarrage de PHP
# (« POST Content-Length exceeds the limit ») serait écrit dans le corps de la réponse. Valable pour
# dev et prod : les erreurs vont dans les journaux (stderr), jamais dans les réponses.
#
# memory_limit : 256M pour toutes les requêtes (FrankenPHP en ZTS : plusieurs requêtes dans un même
# processus). Seul le réencodage GD d'une image de 24 mégapixels (96 Mo décodés, le double pendant la
# rotation EXIF) relève la limite, une image à la fois, sous verrou (GdImageSanitizer).
RUN printf 'upload_max_filesize=6M\npost_max_size=8M\ndisplay_errors=Off\ndisplay_startup_errors=Off\nlog_errors=On\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/zz-uploads.ini

ENV SERVER_NAME=:8080 \
    COMPOSER_ALLOW_SUPERUSER=1

EXPOSE 8080

# --- dev : le code est monte en volume (voir compose.yaml) ---
FROM base AS dev

# APP_ENV non fixe ici : api/.env donne "dev" et phpunit force "test".

# Pilote de couverture (qa:coverage, qa:infection) : dev uniquement, absent de prod.
RUN install-php-extensions pcov && echo "pcov.enabled=1" > /usr/local/etc/php/conf.d/zz-pcov.ini
# Couverture en ligne de commande seulement : pcov n'est pas sûr entre threads. Dans le serveur
# FrankenPHP (PHP ZTS), deux requêtes qui compilent un fichier en même temps le font planter
# (SIGSEGV dans php_pcov_compile_file, conteneur arrêté sans un mot : code 139).
ENV FRANKENPHP_CONFIG="php_ini pcov.enabled 0"

# Dependances installees a la construction ; le volume nomme api_vendor est initialise depuis l image (voir README pour le rafraichir).
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --no-scripts

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]

# --- prod : image autonome, utilisateur non root ---
FROM base AS prod

# Valeurs non secretes (surchargeables). APP_SECRET, DATABASE_URL et CONTACT_PROXY_SECRET doivent etre injectes.
ENV APP_ENV=prod \
    DEFAULT_URI=http://localhost \
    MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

# Paquets signalés par Trivy (HIGH/CRITICAL corrigeables) sur le digest épinglé, au 2026-12-13 :
# - linux-libc-dev (en-têtes du noyau) ne sert qu'à compiler des extensions : purgé, avec ce qui en
#   dépend (libc6-dev, libc-dev-bin, g++, libstdc++-dev), rien de tout cela ne sert à l'exécution ;
# - libc6, libc-bin (même source glibc, versions liées) et libzstd1 servent à l'exécution : mise à
#   jour ciblée de ces seuls paquets, pas d'apt-get upgrade général.
# À retirer dès que le digest épinglé de frankenphp embarque glibc 2.41-12+deb13u6 et
# libzstd1 1.5.7+dfsg-1+deb13u1 (vérifier avec Trivy après chaque montée de digest).
RUN apt-get update \
    && apt-get purge -y --auto-remove linux-libc-dev libc-dev-bin \
    && apt-get install -y --no-install-recommends --only-upgrade libc6 libc-bin libzstd1 \
    && rm -rf /var/lib/apt/lists/*

# Utilisateur d'exécution, UID/GID fixes (1000:1000) : propriétaire du volume monté sur var/media.
RUN groupadd --gid 1000 app \
    && useradd --uid 1000 --gid app --no-create-home --home-dir /app --shell /usr/sbin/nologin app

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader

COPY . .
# .env est exclu de l image (valeurs de dev) ; fichier vide requis par symfony/runtime.
RUN touch .env
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && APP_SECRET=build-time-placeholder CONTACT_PROXY_SECRET=build-time-placeholder \
       DATABASE_URL=postgresql://build:build@localhost:5432/build?serverVersion=17 \
       php bin/console cache:warmup --env=prod

# Seuls var/ (cache, images envoyées : MEDIA_DIR, verrous) et les dossiers de Caddy (XDG_DATA_HOME=/data,
# XDG_CONFIG_HOME=/config) sont accessibles en écriture à app ; le code reste à root, en lecture seule.
# Un volume nommé monté sur var/media reprend à sa création le propriétaire app de ce dossier.
# L'image de base donne à frankenphp la capacité cap_net_bind_service (ports < 1024) : inutile sur
# :8080, on la retire pour que le binaire démarre aussi sous cap_drop: [ALL].
RUN mkdir -p var/cache var/media var/locks var/log var/share \
    && chown -R app:app var /data /config \
    && setcap -r /usr/local/bin/frankenphp

USER app

# SERVER_NAME=:8080 (étape base) : port non privilégié, joignable par le front en http://api:8080.
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=5 \
    CMD ["curl", "--fail", "--silent", "--output", "/dev/null", "http://127.0.0.1:8080/api/health"]

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
