# Plan 6 — mise en production : plan d'implémentation

> **Pour les agents :** sous-skill requis : superpowers:subagent-driven-development (recommandé) ou superpowers:executing-plans, pour exécuter ce plan tâche par tâche. Les étapes utilisent des cases à cocher (`- [ ]`) pour le suivi.

**Objectif :** mettre le nouveau jean-marius.fr en ligne sur le serveur existant, à la place du WordPress. Le déploiement est continu et tiré par le serveur, la préproduction passe avant la bascule, et le retour arrière est possible à tout moment.

**Architecture :**
- La CI publie sur GHCR des images de production durcies, avec une release semver.
- Sur le serveur, une stack compose dédiée tourne derrière le Traefik existant. Un script lancé par un timer systemd déploie la dernière release, sur le modèle d'ArchiLAN.
- Les tâches 1 à 5 sont du code testé en CI. Les tâches 6 à 8 sont des opérations sur le serveur, menées par le contrôleur avec l'accord explicite de Jean à chaque étape, hors boucle de sous-agents.

**Stack technique :**
- Symfony 7.4 / FrankenPHP (mode classique) et Next.js 16 (standalone) ;
- PostgreSQL 17, Docker Compose v2, Traefik v3 (existant) ;
- GitHub Actions, GHCR, git-cliff ;
- bash, systemd et cron sur Debian 12.

**Spec :** `docs/superpowers/specs/2026-12-13-plan-6-production-design.md`, approuvée par Jean le 2026-12-13. Elle s'appuie sur la spec principale (§5, §8.1, §9) et sur `docs/superpowers/plans/2026-12-10-plan-1-bilan-et-reports.md` (section « Plan 6 »).

## Contraintes globales

**Serveur et production partagée**
- Le serveur se joint par `ssh archilan.fr`, avec l'utilisateur `debian`. C'est une **production partagée** : on ne touche jamais à Traefik, aux conteneurs `archilan-*`, ni aux autres projets ou volumes.
- Toute action sur le serveur suppose l'accord explicite de Jean, donné juste avant.
- Dossier de production : `/home/debian/docker/Websites/jean-marius.fr-v2`. Projet compose : `jean-marius-v2`.
- Le dossier du WordPress (`/home/debian/docker/Websites/jean-marius.fr`) n'est jamais modifié. On ne fait qu'y lancer `docker compose stop` ou `start` lors de la bascule ou du retour arrière.

**Noms et réseau**
- Préfixe des noms : `jm-` ou `jean-marius-`. Routeurs Traefik : `jm-web`, `jm-www`, `jm-preprod`. Middleware : `jm-to-apex`.
- Aucun port publié sur l'hôte. Seul le service `web` rejoint le réseau externe `traefik`, avec le label `traefik.docker.network=traefik`, l'entrypoint `websecure` et le certresolver `https`.
- L'API et la base restent sur le réseau interne `jm-internal`, dont le sous-réseau est fixe : `172.31.250.0/24`.

**Images et releases**
- Images publiques `ghcr.io/masterkafey/jean-marius.fr-api` et `ghcr.io/masterkafey/jean-marius.fr-web`, taguées `X.Y.Z` et `sha-<7>`.
- Release GitHub avec le tag `vX.Y.Z`. La version suit les commits conventionnels, et le changelog est produit par git-cliff.

**Préproduction et bascule**
- En préproduction : `SITE_URL=https://preprod.jean-marius.fr`, sans `SITE_INDEXABLE`.
- En production, après la bascule : `SITE_URL=https://jean-marius.fr` et `SITE_INDEXABLE=true`. `www` et `preprod` redirigent alors en 301 vers `https://jean-marius.fr`, en gardant le chemin.

**Variables d'environnement**
- E-mails :
  - `MAILER_DSN=smtps://no_reply%40dyosis.com:<mdp encodé>@ssl0.ovh.net:465` ;
  - `CONTACT_NOTIFY_FROM=no_reply@dyosis.com` ;
  - `CONTACT_NOTIFY_TO=jean.marius@dyosis.com`.
- `CONTACT_PROXY_SECRET` : la même valeur côté `api` et côté `web`.
- `SYMFONY_TRUSTED_PROXIES=172.31.250.0/24`.

**Déploiement continu**
- Timer : `*-*-* 09..21:00/15:00` et `*-*-* 22:00:00`.
- Le déploiement refuse un changement de version majeure sans intervention manuelle.
- Sauvegarde `pg_dump` avant chaque version et chaque jour, conservée 14 jours.
- Une vérification de santé échouée entraîne le retour aux images précédentes.

**Dépôt public**
- Aucun secret dans le dépôt ni dans les images. `deploy/.env.example` ne contient que des valeurs fictives ou vides.

**Conventions de commit**
- Commits en français, avec un sujet en minuscules après `type(scope): `. Lignes de 100 caractères au plus.
- Trailer : `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

**Stack locale**
- `DB_PORT=5433`, `MAILPIT_PORT=8026`. On ne touche jamais aux conteneurs `archilan-*` en local non plus.

## Review Focus

1. **Une nouvelle version dont la santé échoue.** Le script doit relancer les images précédentes, et le site doit de nouveau répondre. Testé en tâche 4 (smoke de déploiement).
2. **Deux passages du timer qui se chevauchent.** Le second doit sortir sans rien faire, grâce au verrou `flock`. Testé en tâche 4.
3. **Deux visiteurs différents qui se trompent de mot de passe derrière Traefik.** Ils ne doivent pas épuiser le quota de Jean, car la limite se fait par IP réelle. Testé en tâche 1.
4. **La préproduction ne doit pas être indexable.** Avec la stack de production et sans `SITE_INDEXABLE`, `robots.txt` doit contenir `Disallow: /`. Testé en tâche 4.
5. **Les images et la base survivent à un redéploiement.** Un fichier envoyé avant une montée de version est encore servi après. Testé en tâche 4.

---

### Task 1: sécurité des comptes (reports du plan 1)

**Fichiers :**
- Modifier :
  - `web/src/features/auth/actions.ts` : transmettre l'IP du client, avec le helper `proxyHeaders` du contact ;
  - `api/src/Auth/.../LoginController.php` : lire l'IP via le service `ClientIp` du contact ;
  - la configuration du limiteur de connexion, pour ajouter un limiteur par IP (clé IPv6 en /64) ;
  - `api/src/Kernel.php` : le garde-fou de prod refuse aussi la valeur de dev connue de `APP_SECRET` ;
  - le hash factice (clé de cache) ;
  - le rehash du mot de passe à la connexion.
- Créer : `app:token:purge`, la commande console qui supprime les jetons expirés.
- Tests : unitaires et d'intégration côté API ; Vitest pour l'action.

**Interfaces :**
- Produit : `app:token:purge`, qui affiche `N jetons supprimés.` et sort avec le code 0. La tâche 4 l'utilise dans le cron.
- Consomme :
  - `web/src/features/contact/proxyHeaders.ts` (`X-Client-Ip` et le secret du proxy) ;
  - `ClientIp` côté API.

**Étapes :**
- [ ] **Étape 1 : écrire les tests, qui doivent échouer.**
  - L'action de login envoie `X-Client-Ip` et le secret quand `CONTACT_PROXY_SECRET` est défini.
  - Côté API :
    - 5 échecs depuis l'IP A n'empêchent pas une connexion réussie depuis l'IP B, si le compte n'est pas verrouillé par la limite propre au compte ;
    - deux IPv6 du même /64 partagent le quota.
  - Le Kernel en `prod` lève une exception si `APP_SECRET` vaut `change-me-dev-only-not-a-secret`.
  - Après une connexion avec un hash d'anciens paramètres, le hash stocké est mis à jour.
  - `app:token:purge` supprime les jetons expirés et garde les jetons valides.
- [ ] **Étape 2 : implémenter.** Reprendre les classes du contact sans les dupliquer : déplacer dans un espace partagé si nécessaire.
- [ ] **Étape 3 : vérifier.**
  - Lancer `composer qa` (complet, Infection compris), puis régénérer le contrat si une route change, puis `pnpm qa`.
  - Commit : `feat(auth): ip réelle au login, rehash et purge des jetons`.

### Task 2: images de production durcies et santé

**Fichiers :**
- Modifier :
  - `api/Dockerfile` (cible `prod`) :
    - un utilisateur non root `app`, propriétaire de `/app/var/{cache,media,locks}` ;
    - une image de base épinglée par digest ;
    - suppression de `apt-get upgrade` ;
    - un `HEALTHCHECK` sur `/api/health`.
  - `web/Dockerfile` (cible `prod`) : un `HEALTHCHECK` sur `/` ou sur une route légère.
  - Le contrôleur de santé (`HealthController.php`) : il exécute `SELECT 1` par DBAL et renvoie 503 avec `{"status":"degraded"}` en cas d'échec.
  - `api/openapi.json` et les types web générés.
  - `api/.env.example` (un `DATABASE_URL` de prod, en exemple) et `web/.gitignore` (`!.env.example`).
- Créer : `api/.dockerignore` et `web/.dockerignore`, qui excluent les tests, `var/`, `node_modules`, `.env*` sauf l'exemple, et les scripts de dev.
- Tests :
  - intégration : santé OK ; santé à 503 quand la connexion échoue, avec une connexion simulée ;
  - CI : les images se construisent, Trivy passe, et la stack e2e reste verte.

**Interfaces :**
- Produit, pour la tâche 4 :
  - `GET /api/health` : 200 `{"status":"ok"}` ou 503 ;
  - un `HEALTHCHECK` dans les deux images, pour que `docker compose ps` affiche `healthy`.

**Étapes :**
- [ ] **Étape 1 : écrire les tests de santé.** Ils doivent échouer.
- [ ] **Étape 2 : implémenter** la santé, les Dockerfiles et les `.dockerignore`.
- [ ] **Étape 3 : vérifier l'image API.**
  - Construire `docker build --target prod api`, puis lancer `docker run --rm <img> id -u`. La sortie ne doit pas être `0`.
  - Lancer la stack e2e (README) : `pnpm e2e` doit passer.
  - Vérifier que `docker inspect` montre l'état de santé à `healthy` sur l'API et le web.
- [ ] **Étape 4 : passer les gates et committer.**
  - Lancer `composer qa`, puis `pnpm qa`.
  - Commit : `build: images de production non root avec contrôle de santé`.

### Task 3: publication des images et release semver

**Fichiers :**
- Modifier : `.github/workflows/ci.yml`. Ajouter un job `release`, sur `push` vers `main` uniquement, avec `needs:` sur tous les checks requis :
  - il calcule la version suivante à partir des commits conventionnels depuis le dernier tag `v*`, avec git-cliff (`--bumped-version`) ;
  - s'il n'y a rien à publier (que des `docs`, `test` ou `chore`), il ne fait rien ;
  - sinon, il construit et pousse les deux images taguées `X.Y.Z` et `sha-<7>`, puis crée le tag `vX.Y.Z` et la release GitHub avec le changelog de la version.
- Créer : `cliff.toml`, qui regroupe les commits par type, en français : Fonctionnalités, Corrections, Performances.
- Permissions : `contents: write` et `packages: write` sur le job `release` seulement. Les autres jobs gardent `contents: read`.
- Actions épinglées par SHA, comme le reste du workflow.

**Interfaces :**
- Produit, pour la tâche 4 :
  - la dernière release est lisible par `GET https://api.github.com/repos/MasterKafey/jean-marius.fr/releases/latest`, via `tag_name` ;
  - pour `vX.Y.Z`, les images `…-api:X.Y.Z` et `…-web:X.Y.Z` existent.

**Étapes :**
- [ ] **Étape 1 : écrire `cliff.toml`, puis le vérifier en local.**
  - Lancer `git cliff --bumped-version` (via l'image Docker `orhunp/git-cliff`, version épinglée).
  - Le résultat attendu est `v0.1.0`, ou la version cohérente avec l'historique s'il n'y a aucun tag. Justifier la version initiale.
- [ ] **Étape 2 : écrire le job `release`.**
  - Le valider avec `actionlint`, via son image Docker épinglée.
  - Lancer `act` n'est pas exigé.
- [ ] **Étape 3 : committer.** Commit : `ci: publication des images et release semver sur main`.

> La première publication a lieu à la fusion de cette branche. Jean devra alors passer les deux paquets GHCR en public, dans les réglages du paquet ; c'est noté au README en tâche 5.

### Task 4: stack de production, déploiement continu, bascule

**Fichiers à créer dans `deploy/` :**
- `compose.prod.yaml` :
  - services `database` (postgres:17-alpine, volume `jm-pgdata`), `api` (volume `jm-media` sur `/app/var/media`) et `web` ;
  - images `${JM_IMAGE_API}:${JM_VERSION}` et `${JM_IMAGE_WEB}:${JM_VERSION}` ;
  - `restart: unless-stopped` ;
  - réseau `jm-internal` (`172.31.250.0/24`), plus le réseau externe `traefik` pour `web` seulement ;
  - les labels Traefik de la préproduction : le routeur `jm-preprod` sur ``Host(`preprod.jean-marius.fr`)``.
- `compose.live.yaml` : un override appliqué après la bascule. Il contient :
  - le routeur `jm-web` sur ``Host(`jean-marius.fr`)`` ;
  - les routeurs `jm-www` et `jm-preprod`, tous deux avec le middleware `jm-to-apex` (redirectregex vers `https://jean-marius.fr${path}`, en 301).
- `.env.example` : toutes les variables listées dans la spec, avec des valeurs vides ou fictives. Il contient aussi `JM_VERSION=`, `JM_LIVE=0` et les variables `JM_IMAGE_*`.
- `jean-marius-deploy.sh` (options `--dry-run` et `--dir`), qui suit le modèle d'ArchiLAN :
  1. prendre le verrou `flock` ;
  2. lire `releases/latest`. L'URL se surcharge par `JM_RELEASE_URL` pour les tests. Si la version ne change pas, sortir sans rien écrire ;
  3. si la version majeure change, sortir en signalant le refus ;
  4. tirer les images, faire un `pg_dump` compressé dans `backups/`, copier `.env` en `.env.bak-avant-<v>`, mettre à jour `JM_VERSION`, jouer `doctrine:migrations:migrate`, puis relancer `api` et `web`. Si `JM_LIVE=1`, inclure `compose.live.yaml` ;
  5. vérifier pendant 300 s au plus que `api` et `web` sont `healthy` et que `/api/health` répond 200 depuis le conteneur web ;
  6. en cas d'échec, remettre l'ancien `JM_VERSION` et relancer. Garder la sauvegarde.
- `jean-marius-deploy.service` et `jean-marius-deploy.timer`, avec le créneau des contraintes globales.
- `jean-marius-backup.sh` : la sauvegarde quotidienne, avec purge au-delà de 14 jours.
- `crontab.txt` : les entrées de l'hôte.
  - `03:10` : `app:contact:purge` et `app:token:purge` ;
  - `03:30` : la sauvegarde.
- `switch.sh` : `--to-new` ou `--to-wordpress`, avec un `--dry-run`.
  - `--to-new` :
    1. `docker compose stop` sur le projet WordPress ;
    2. passer `JM_LIVE=1`, `SITE_URL=https://jean-marius.fr` et `SITE_INDEXABLE=true` ;
    3. relancer `web` avec `compose.live.yaml`.
  - `--to-wordpress` : l'inverse. Le WordPress est redémarré avec `docker compose start` en dernier, une fois le routeur `jm-web` retiré.
- `tests/deploy-smoke.sh`, plus un job CI `deploy-smoke`. Le smoke crée un réseau local `traefik` et construit les images locales sous deux versions, `1.0.0` et `1.0.1`. Il sert un faux `releases/latest` depuis un fichier, puis vérifie :
  1. une installation de `1.0.0` saine ;
  2. le passage de `1.0.0` à `1.0.1` : la santé est OK et `JM_VERSION=1.0.1` ;
  3. un fichier média envoyé en `1.0.0` est encore servi en `1.0.1` ;
  4. le passage de `1.0.1` à une version cassée (`1.0.2`, dont le healthcheck échoue) : retour à `1.0.1`, et le site répond ;
  5. deux exécutions simultanées : la seconde sort grâce au verrou ;
  6. sans `SITE_INDEXABLE`, `robots.txt` contient `Disallow: /` ;
  7. un saut de version majeure (`2.0.0`) est refusé.
- Le job CI lance aussi `shellcheck` sur `deploy/*.sh`.

**Interfaces :**
- Consomme :
  - tâche 2 : santé et `HEALTHCHECK` ;
  - tâche 3 : les noms des images et la release ;
  - tâche 1 : `app:token:purge`.

**Étapes :**
- [ ] **Étape 1 : écrire `tests/deploy-smoke.sh`.** Il contient les sept vérifications ci-dessus. Il doit échouer tant que les scripts n'existent pas.
- [ ] **Étape 2 : écrire les compose, les scripts, les unités systemd et `crontab.txt`.**
- [ ] **Étape 3 : vérifier en local.**
  - Lancer `bash deploy/tests/deploy-smoke.sh`. Tout doit passer.
  - Lancer `shellcheck deploy/*.sh deploy/tests/*.sh`. Aucune alerte.
  - Lancer `docker compose -f deploy/compose.prod.yaml -f deploy/compose.live.yaml config`. La configuration doit être valide, et ne doit publier aucun port.
  - Le smoke se nettoie entièrement à la fin. Il ne doit jamais toucher la stack de dev ni la stack e2e : utiliser le projet `jm-smoke`.
- [ ] **Étape 4 : committer.** Ajouter le job CI `deploy-smoke` aux checks. Commit : `feat(deploy): stack de production, déploiement continu et bascule`.

### Task 5: README « Production »

**Fichiers :**
- Modifier : `README.md`, en ajoutant une section « Production », en français simple et en phrases courtes.

**Contenu :**
1. **Vue d'ensemble.** Le serveur, le dossier, la stack, et Traefik partagé. Rappeler qu'on ne touche à rien d'autre.
2. **Installation initiale.** C'est une liste numérotée de commandes :
   1. créer le dossier ;
   2. copier `deploy/` ;
   3. créer `.env` depuis l'exemple. Générer `APP_SECRET`, le mot de passe postgres et `CONTACT_PROXY_SECRET` avec `openssl rand -hex 32`. Jean saisit lui-même le mot de passe SMTP, encodé en URL ;
   4. faire la première installation en préproduction avec `jean-marius-deploy.sh` ;
   5. créer les comptes : `app:account:create jean.marius@dyosis.com owner --password-stdin` tapé par Jean, puis le compte agent (sans jeton : il travaille par l'admin) ;
   6. installer le timer et le cron.
3. **Variables.** Un tableau de toutes les variables : le service concerné, le rôle, et si la valeur est secrète.
4. **Déploiement continu.** Le fonctionnement, le dry-run, les journaux (`journalctl -u jean-marius-deploy`), et la version majeure qui demande une intervention manuelle.
5. **Images GHCR.** Les passer en public une seule fois, après la première release.
6. **Bascule et retour arrière.** `switch.sh --to-new` et `switch.sh --to-wordpress`, avec les vérifications à faire après chacune.
7. **Sauvegardes et restauration.** La commande `pg_restore` exacte. Signaler qu'il n'y a pas de copie hors du serveur.
8. **Search Console.** Le pas-à-pas pour Jean : propriété « Domaine » avec un enregistrement TXT chez OVH, ou propriété « Préfixe d'URL ». Puis envoi de `https://jean-marius.fr/sitemap.xml`.
9. **Ordre de mise en service.** Préproduction, puis reprise des 3 contenus (renvoi vers la section existante), puis saisie des textes légaux, puis validation par Jean, puis bascule, puis Search Console.

**Étapes :**
- [ ] **Étape 1 : rédiger la section.**
- [ ] **Étape 2 : relire.** Chaque commande doit correspondre aux scripts de la tâche 4, aux noms des variables du code et aux commandes console réelles.
- [ ] **Étape 3 : committer.** Commit : `docs: mise en production`.

---

## Opérations sur le serveur (hors boucle SDD, menées par le contrôleur avec Jean)

Ces étapes ont lieu **après la fusion** de la branche. Il faut que la première release soit publiée et que Jean ait passé les paquets GHCR en public. Chaque étape est présentée à Jean et exécutée seulement après son accord.

### Opération 6 : installation en préproduction
- [ ] Vérifier l'état du serveur, en lecture seule : Traefik, le réseau `traefik`, l'espace disque, et l'absence de collision de noms (`docker ps`, `docker network ls`).
- [ ] Avec l'accord de Jean :
  1. créer le dossier et y copier `deploy/` ;
  2. générer les secrets dans `.env`. Jean saisit le mot de passe SMTP ;
  3. lancer `./jean-marius-deploy.sh --dry-run`, puis `./jean-marius-deploy.sh` (README, « Installation initiale ») : le script tire les images, démarre la base, la sauvegarde, joue les migrations et attend que tout soit sain.
- [ ] Vérifier que `https://preprod.jean-marius.fr` répond avec un certificat valide, que `robots.txt` contient `Disallow: /`, et que `/api/health` passe par le conteneur web.
- [ ] Créer les comptes. Jean tape son mot de passe. Le compte agent travaille par l'admin : pas de jeton en production, l'API n'étant pas exposée. Un jeton ne sera émis que si l'accès à l'API est ouvert un jour.
- [ ] Avec l'accord de Jean : installer le timer et le cron. Vérifier un passage à vide en `--dry-run`.
- [ ] Faire un envoi de test du formulaire de contact. Jean confirme qu'il a reçu l'e-mail sur `jean.marius@dyosis.com`.

### Opération 7 : contenus et validation
- [ ] L'agent ressaisit les 3 contenus repris en préproduction, en suivant la procédure « Reprise du WordPress » du README, et les soumet à la validation de Jean.
- [ ] Jean saisit les mentions légales et les textes de la page contact, puis valide le site sur son téléphone et son ordinateur.

### Opération 8 : bascule et Search Console
- [ ] Avec l'accord de Jean : lancer `switch.sh --to-new`.
- [ ] Vérifier :
  - `https://jean-marius.fr` sert le nouveau site ;
  - `www` et `preprod` répondent en 301 vers l'apex ;
  - `robots.txt` autorise l'indexation et pointe vers `sitemap.xml` ;
  - les anciennes URL WordPress répondent en 301, en échantillonnant la table ;
  - le formulaire de contact fonctionne.
- [ ] Jean ajoute le site dans Search Console et soumet le sitemap.
- [ ] Le WordPress reste arrêté et intact. Le retour arrière se fait par `switch.sh --to-wordpress`.
