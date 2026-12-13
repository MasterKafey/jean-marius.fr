# Plan 6 — mise en production : conception

Ce document complète la spec principale (`2026-12-10-refonte-jean-marius-fr-design.md`, §5 hébergement, §8.1 déploiement, §9). Il reprend aussi les reports listés dans `2026-12-10-plan-1-bilan-et-reports.md`, section « Plan 6 », et les procédures du README : reprise du WordPress (plan 5) et purge des messages (plan 4).

## Intention

Mettre le nouveau jean-marius.fr en ligne à la place du WordPress, sans casser la production partagée qui l'héberge, et pouvoir revenir en arrière à tout moment. Ensuite, chaque fusion dans `main` arrive en ligne toute seule, comme pour ArchiLAN.

## Ce qu'on a constaté sur le serveur (2026-12-13, lecture seule)

**Machine**
- Le serveur est `ssh archilan.fr` (hôte `ns310193`, Debian 12, 8 cœurs, 31 Go de RAM). Le disque est occupé à 83 %, avec 300 Go libres. Le swap est presque plein (1,4 Go sur 1,5 Go), mais 23 Go de RAM restent disponibles.
- **C'est une production partagée.** La machine fait tourner ArchiLAN (api-web, frontend, worker, postgres, minio, mercure, rabbitmq, bugsink…), Mimir, Vaultwarden, une seedbox, Dolibarr, des bots, etc.

**Réseau et certificats**
- Traefik v3.6 tourne dans `/home/debian/docker/Traefik`, en provider docker avec `exposedbydefault=false`, sur le réseau `traefik`.
- Les entrypoints sont `web` (redirigé vers HTTPS) et `websecure`. Le résolveur de certificats s'appelle `https` (ACME tlschallenge).

**DNS**
- `jean-marius.fr` pointe déjà sur ce serveur (188.165.200.161), et la zone DNS est chez OVH.
- Jean a ajouté le 2026-12-13 :
  - `preprod.jean-marius.fr` A → 188.165.200.161 ;
  - `www.jean-marius.fr` CNAME → jean-marius.fr.
- Ces deux entrées sont vérifiées chez OVH.

**WordPress actuel**
- Il tourne dans `/home/debian/docker/Websites/jean-marius.fr`, en compose : projet `jean-mariusfr`, services `wordpress.jean-marius.fr` et `database.jean-marius.fr` (mysql 8).
- Son routeur Traefik s'appelle `jean-marius`, avec la règle ``Host(`jean-marius.fr`)``.

**Modèle de déploiement à reprendre**
- ArchiLAN se déploie avec `archilan-deploy.sh`, lancé par `archilan-deploy.timer`, toutes les 15 min de 9 h à 22 h.
- À chaque passage, le script lit la dernière release GitHub, tire les images, sauvegarde la base, joue les migrations et relance. Il vérifie ensuite la santé pendant 5 min au plus, puis revient en arrière en cas d'échec.
- Le dossier contient aussi un `flock`, un `.deploy-state`, des sauvegardes horodatées et des `.env.bak-avant-<version>`.

**E-mails**
- `dyosis.com` est chez OVH (MX OVH), avec un SPF `v=spf1 a mx include:mx.ovh.com ~all`.

## Décisions de Jean

- **Hébergement :** le serveur existant (archilan.fr), derrière le Traefik existant. Pas de nouveau VPS.
- **Préproduction :** `preprod.jean-marius.fr`.
- **www :** `www.jean-marius.fr` existe désormais. Après la bascule, il redirige vers `jean-marius.fr`.
- **E-mails :**
  - le formulaire envoie depuis `no_reply@dyosis.com`, par le SMTP d'OVH (`ssl0.ovh.net:465`) ;
  - les notifications arrivent à `jean.marius@dyosis.com` ;
  - Jean saisit lui-même le mot de passe dans le `.env` du serveur, et ce mot de passe ne passe jamais par la conversation ni par le dépôt.
- **Déploiement :** c'est le serveur qui tire, comme pour ArchiLAN (approche A ci-dessous).

## Objectifs

1. **Images de production publiées.** Sur `main`, après les checks, la CI construit les images `api` et `web` (cible `prod`) et les pousse sur GHCR (`ghcr.io/masterkafey/jean-marius.fr-api` et `-web`). Elle crée aussi une release GitHub taguée, avec un changelog tiré des commits conventionnels.
2. **Images de production solides.** Ce sont les reports du plan 1 :
   - l'image API ne tourne pas en root ;
   - les deux images ont un `HEALTHCHECK` ;
   - `/api/health` vérifie aussi la base ;
   - un `.dockerignore` écarte les tests et les scripts des images ;
   - l'image de base est épinglée par digest, plutôt que par un `apt-get upgrade` non reproductible.
3. **Stack de production versionnée dans le dépôt.**
   - `deploy/compose.prod.yaml` décrit `database` (postgres), `api` et `web`, sur un réseau interne propre au projet.
   - Seul `web` rejoint le réseau externe `traefik`, avec les labels de routage. L'API n'est pas exposée à Traefik : le front lui parle en interne, comme en dev.
   - Le volume `var/media` est persistant, tout comme la base.
   - Un `deploy/.env.example` liste toutes les variables, sans aucune valeur secrète.
4. **Déploiement continu tiré par le serveur.**
   - `deploy/jean-marius-deploy.sh`, avec `.service` et `.timer`, reprend le modèle ArchiLAN : dernière release, `flock`, sauvegarde `pg_dump` avant chaque version, `.env.bak-avant-<version>`, migrations, relance, vérification de santé, puis retour arrière automatique en cas d'échec.
   - Le script a un mode `--dry-run`.
   - Le timer reprend le même créneau qu'ArchiLAN : toutes les 15 min de 9 h à 22 h.
5. **Préproduction puis bascule.**
   - Le nouveau site tourne d'abord sur `preprod.jean-marius.fr` uniquement, avec `SITE_URL=https://preprod.jean-marius.fr` et sans `SITE_INDEXABLE`, donc fermé aux moteurs.
   - Jean le valide sur ses appareils. L'agent y ressaisit les 3 contenus repris, selon la procédure du README.
   - La bascule est une procédure documentée et scriptée (`deploy/switch.sh`, ou des étapes du README) :
     1. arrêter le WordPress, ce qui libère la règle `jean-marius.fr`, sans supprimer ses volumes ;
     2. passer `SITE_URL=https://jean-marius.fr` et `SITE_INDEXABLE=true` ;
     3. ajouter les règles `jean-marius.fr` et `www.jean-marius.fr`, avec un middleware de redirection de `www` vers l'apex. `preprod` redirige alors aussi vers l'apex.
   - **Retour arrière :** une procédure inverse en une commande. On rend `jean-marius.fr` au WordPress, et le nouveau site redevient la préproduction.
6. **Exploitation.**
   - **Purge des messages :** une entrée cron sur l'hôte appelle chaque nuit la commande de purge des messages de contact, par `docker compose exec`. La purge des jetons expirés suit le même chemin, voir l'objectif 7.
   - **Sauvegarde de la base :** elle est prise avant chaque déploiement, plus une fois par jour. La rétention est de 14 jours, comme ArchiLAN. Les sauvegardes restent dans le dossier du projet.
   - **Documentation :** le README reçoit une section « Production » qui couvre l'installation initiale, les variables, le déploiement, la bascule, le retour arrière, les sauvegardes et la restauration.
7. **Sécurité des comptes (reports du plan 1).**
   - Le limiteur de connexion voit la vraie IP du client : l'action de login transmet l'IP avec le secret du proxy, et `trusted_proxies` couvre le réseau Docker. Un limiteur par IP est ajouté, avec une clé IPv6 en /64.
   - Le mot de passe est rehashé à la connexion.
   - Une commande purge les jetons expirés.
   - Le garde-fou prod du Kernel refuse aussi la valeur de dev connue de `APP_SECRET`, avec un test négatif.
8. **Mise en service.**
   - **Comptes :** création du compte de Jean (propriétaire) et du compte agent en production, par les commandes console existantes. Jean choisit son mot de passe lui-même.
   - **Reprise :** l'agent ressaisit les 3 contenus via l'admin de préproduction.
   - **Saisie par Jean :** les mentions légales et les textes du contact.
   - **Search Console :** vérification de `jean-marius.fr` et envoi du sitemap. C'est Jean qui le fait, sous son compte Google, avec un pas-à-pas dans le README. Si la méthode choisie est l'enregistrement DNS TXT, c'est aussi Jean qui l'ajoute chez OVH.

## Non-objectifs

- **Pas de nouveau serveur, ni de nouveau Traefik.** On ne touche ni à la configuration de Traefik ni aux autres projets.
- **Pas de supervision externe** (uptime, alerting) au-delà du contrôle de santé du déploiement. Cela pourra venir plus tard.
- **Pas d'e-mail de synthèse pour le seuil anti-spam.** C'est une question ouverte, hors de ce plan.
- **Pas de suppression du WordPress.** Il reste arrêté mais intact après la bascule. Sa suppression est une décision ultérieure de Jean.

## Anti-objectifs

L'implémentation échoue, même si elle marche techniquement, si :
- **une autre production du serveur est perturbée.** Cela vaut pour ArchiLAN, Traefik, les bases et les volumes, mais aussi pour un nom de routeur, de service, de réseau ou de conteneur qui entrerait en collision, et pour un port publié sur l'hôte. Tous les noms du projet sont préfixés `jm-` ou `jean-marius-`. Aucun port n'est publié : seul Traefik expose ;
- **un secret entre dans le dépôt public ou dans une image** : mot de passe SMTP, `APP_SECRET`, mot de passe de la base, secret du proxy ;
- **la préproduction est indexable**, ou bien la production ne l'est pas après la bascule ;
- **la bascule ne peut pas être annulée** rapidement, ou bien le WordPress et sa base sont perdus ;
- **l'agent agit sous le compte de Jean.** Cela vaut pour Search Console, OVH et le mot de passe du compte propriétaire ;
- **une action est faite sur le serveur sans l'accord explicite de Jean.** L'installation initiale, la bascule et chaque intervention manuelle sont présentées à Jean avant d'être exécutées.

## Contraintes

- **Variables de production :**
  - `APP_SECRET`, `DATABASE_URL` (et le mot de passe postgres) ;
  - `SITE_URL`, `SITE_INDEXABLE` ;
  - `API_INTERNAL_URL` ;
  - `MAILER_DSN`, avec `smtp://no_reply%40dyosis.com:<mdp>@ssl0.ovh.net:465` à adapter au format Symfony ;
  - `CONTACT_FROM=no_reply@dyosis.com` et `CONTACT_TO=jean.marius@dyosis.com`, en reprenant les noms réels des variables `CONTACT_*` du code ;
  - `CONTACT_PROXY_SECRET` (identique sur api et web), et les autres `CONTACT_*` ;
  - les variables d'auth et de session existantes.
  - Toutes sont générées ou saisies sur le serveur, jamais commitées.
- **Visibilité des images GHCR :** publiques, puisque le dépôt est public et que les images ne contiennent aucun secret. Le serveur les tire donc sans authentification.
- **Releases :** la version suit les commits conventionnels (semver). Le script de déploiement refuse un changement de version majeure sans intervention manuelle, comme ArchiLAN.
- **Contrôle de santé :** le script vérifie `/api/health` (base comprise) et la page d'accueil du web, dans le conteneur ou par le réseau interne, sans dépendre du DNS.
- **Serveur :** les commandes sur le serveur passent par `ssh archilan.fr`, avec l'utilisateur `debian` (membre du groupe docker, sudo disponible).

## Approches envisagées

| Approche | Décision |
|---|---|
| **A. Le serveur tire** : un timer systemd et un script, qui lisent la dernière release et tirent depuis GHCR (modèle ArchiLAN) | **Retenue par Jean.** Aucune clé du serveur dans GitHub. C'est le même fonctionnement qu'ArchiLAN. Le délai va jusqu'à 15 min. |
| B. GitHub pousse en SSH | Écartée : une clé SSH vers une production partagée dormirait dans les secrets d'un dépôt public. |
| C. Déploiement manuel | Écartée : la spec demande un déploiement par la CI, et il faudrait y penser à chaque version. |

## Décisions du concepteur (Claude ; Jean peut les corriger)

- **Une seule stack de production**, qui sert d'abord de préproduction puis de production. Il n'y a pas deux environnements permanents, car la préproduction n'est utile qu'avant la bascule. Après, `preprod.jean-marius.fr` redirige vers l'apex.
- **L'API n'est pas routée par Traefik.** Le front l'appelle en interne. Les images téléversées sont servies par le front, comme en dev (`/media`).
- **Noms :**
  - dossier `/home/debian/docker/Websites/jean-marius.fr-v2` ; le dossier du WordPress n'est pas touché ;
  - projet compose `jean-marius-v2` ;
  - routeur Traefik `jm-web` ; le routeur WordPress s'appelle `jean-marius`, il n'y a donc pas de collision.
- **Le script de déploiement est versionné dans le dépôt** (`deploy/`) puis copié sur le serveur à l'installation. Il ne se met pas à jour tout seul.
- **Sauvegardes :** quotidiennes et avant chaque déploiement, gardées 14 jours, dans le dossier du projet. Une copie hors du serveur n'est pas prévue ici ; c'est un point à signaler à Jean.

## Précisions après la relecture par le builder

**Ce que le code montre déjà**
- **Images de production.**
  - L'API tourne en root, en mode FrankenPHP classique, sans worker (`api/Dockerfile`).
  - Le web tourne en `nodeapp`.
  - Aucune des deux images n'a de `HEALTHCHECK`.
  - Les fichiers envoyés vont dans `/app/var/media` (`MEDIA_DIR`), et `var/locks` doit être inscriptible.
  - L'`apt-get upgrade` non reproductible est dans `api/Dockerfile`.
- **`/api/health`** renvoie un `ok` statique. Il doit vérifier la base : un `SELECT 1` par DBAL, avec une réponse 503 en cas d'échec et `openapi.json` mis à jour.
- **Accès à l'API depuis le web.** Le web appelle l'API par `API_INTERNAL_URL`. `/media` est une route du front qui relaie l'API.
- **Noms réels des variables.**
  - Contact : `CONTACT_NOTIFY_FROM=no_reply@dyosis.com` et `CONTACT_NOTIFY_TO=jean.marius@dyosis.com` (et non `CONTACT_FROM` et `CONTACT_TO`).
  - Autres variables du contact : `CONTACT_PROXY_SECRET`, `CONTACT_RATE_LIMIT`, `CONTACT_DAILY_LIMIT` et `CONTACT_ALTCHA_MAX_NUMBER`.
  - Côté API : `SITE_URL`, `DEFAULT_URI`, `MESSENGER_TRANSPORT_DSN`, `MEDIA_DIR` et `SYMFONY_TRUSTED_PROXIES`.
  - Côté web : `API_INTERNAL_URL`, `CONTACT_PROXY_SECRET`, `SITE_URL` et `SITE_INDEXABLE`.
  - La session n'a aucune variable d'environnement : un cookie `jm_session`, avec une durée de vie fixée en constante.
- **`MAILER_DSN`** : `smtps://no_reply%40dyosis.com:<mdp encodé>@ssl0.ovh.net:465`.
- **Garde-fou sur `APP_SECRET`.** Aujourd'hui, il refuse seulement une valeur vide. Il doit aussi refuser `change-me-dev-only-not-a-secret`.
- **CI.** Le job `images` construit les images et passe Trivy, sans les pousser. Les droits sont `contents: read`. La publication demande `packages: write` et `contents: write` pour la release, sur `main` seulement.
- **Limite de connexion.** L'action de login ne transmet pas l'IP du visiteur. Il faut reprendre le schéma du contact : l'en-tête `X-Client-Ip` accompagné du secret du proxy.
- **Commandes console existantes :**
  - `app:account:create <email> <owner|agent> [--password-stdin]` ;
  - `app:contact:purge` ;
  - `app:token:issue` et `app:token:revoke`.

  Il n'existe pas encore de commande de purge des jetons : `app:token:purge` est à créer.

**Ce que je décide (choix de Claude)**
- **Releases :** le changelog est produit par git-cliff, avec des tags `vX.Y.Z`. Les images portent la version et le SHA.
- **Image de base :** elle est épinglée par digest. Trivy reste une gate.
- **API sans root :** elle tourne sous un utilisateur dédié, propriétaire de `var/{cache,media,locks}`.
- **`HEALTHCHECK` :** les images reprennent les sondes de `compose.e2e.yaml`.
- **Réseaux :**
  - `SYMFONY_TRUSTED_PROXIES` reçoit le sous-réseau fixe du réseau interne du projet ;
  - le label `traefik.docker.network=traefik` est ajouté, car `web` est sur deux réseaux.
- **Cron nocturne :** il lance `app:contact:purge` et `app:token:purge`.
- **Petits reports du plan 1 inclus :**
  - la clé de cache du hash factice ;
  - un `DATABASE_URL` de production dans `.env.example` ;
  - `!.env.example` dans `web/.gitignore`.
- **Reports différés :**
  - le passage de la stack e2e sur la cible prod ;
  - l'EntityManager fermé après une violation d'unicité, sans objet sans mode worker.

## Laissé au builder

- Le format exact du tag de release, et l'outil qui produit le changelog.
- Le découpage en tâches, et ce qui se teste en CI ou seulement sur le serveur.
- Comment tester le script de déploiement hors du serveur : `--dry-run`, un shellcheck, et une exécution contre une stack locale si c'est raisonnable.
