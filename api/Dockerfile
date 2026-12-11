# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.4 AS base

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

# --- prod : image autonome ---
FROM base AS prod

# Valeurs non secretes (surchargeables). APP_SECRET et DATABASE_URL doivent etre injectes.
ENV APP_ENV=prod \
    DEFAULT_URI=http://localhost \
    MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

# Correctifs de securite Debian publies depuis la construction de l'image de base (gate Trivy).
RUN apt-get update && apt-get upgrade -y --no-install-recommends \
    && rm -rf /var/lib/apt/lists/*

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader

# Dossier des images (MEDIA_DIR) : à monter sur un volume ; l'utilisateur d'exécution (root dans l'image
# FrankenPHP) y écrit. Avec un autre utilisateur, il faut lui donner ce dossier.
RUN mkdir -p var/media

COPY . .
# .env est exclu de l image (valeurs de dev) ; fichier vide requis par symfony/runtime.
RUN touch .env
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && APP_SECRET=build-time-placeholder DATABASE_URL=postgresql://build:build@localhost:5432/build?serverVersion=17 php bin/console cache:warmup --env=prod

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
