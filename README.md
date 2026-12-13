# jean-marius.fr

Site vitrine d'un architecte freelance, conçu comme une vitrine de code : architecture, tests et chaîne de qualité sont versionnés et vérifiés automatiquement à chaque modification. Monorepo :

- `api/` : API REST Symfony 7.4 (PHP 8.4, FrankenPHP), modules DDD `src/<Module>/{Domain,Application,Infrastructure}`
- `web/` : front Next.js 16 (Node 24, pnpm 10), client typé généré depuis le contrat OpenAPI
- `compose.yaml` et `compose.e2e.yaml` : stack de développement et stack de tests de bout en bout

## Prérequis

- Docker (Compose v2+)
- Node 24 et pnpm 10 pour lancer les commandes du front en local (`web/`). L'API se pilote entièrement dans Docker : aucune installation locale de PHP n'est nécessaire.

## Démarrage

```bash
cp .env.example .env   # optionnel : des valeurs de développement par défaut existent
docker compose up
```

- API : http://localhost:8080 (santé : `curl localhost:8080/api/health` renvoie `{"status":"ok"}`)
- Front : http://localhost:3000
- PostgreSQL 17 : `localhost:5432`
- Mailpit (e-mails de développement, dont les notifications de contact) : `http://localhost:${MAILPIT_PORT:-8025}`

Si le port 5432 est déjà pris sur votre machine : `DB_PORT=5433 docker compose up`. Si 8025 l'est aussi (une autre boîte Mailpit) : `MAILPIT_PORT=8026`.

### Page contact

Le formulaire de `/contact` enregistre chaque message, puis prévient Jean par e-mail. Aucune vraie adresse ni aucun vrai secret n'est versionné : en développement et en e2e, toutes les valeurs sont factices.

| Variable | Côté | Rôle | Développement (`api/.env`, `compose.yaml`) | E2e (`compose.e2e.yaml`) |
| --- | --- | --- | --- | --- |
| `MAILER_DSN` | API | transport des e-mails | `smtp://mailpit:1025` | `smtp://mailpit:1025` |
| `SITE_URL` | API | base du lien `<SITE_URL>/admin/messages/<id>` de la notification | `http://localhost:3000` | `http://localhost:3000` |
| `CONTACT_NOTIFY_TO` | API | destinataire de la notification | `jean@example.com` | `jean@example.com` |
| `CONTACT_NOTIFY_FROM` | API | expéditeur, l'adresse du site (jamais celle du visiteur, qui est en `Reply-To`) | `site@example.com` | `site@example.com` |
| `CONTACT_PROXY_SECRET` | API **et** web | secret partagé qui rend fiable l'IP du visiteur transmise par le front (`X-Client-Ip`) | `dev-only-secret` | `e2e-only-not-a-secret` |
| `CONTACT_RATE_LIMIT` | API | envois acceptés par heure et par IP de visiteur | `5` | `3` |
| `CONTACT_DAILY_LIMIT` | API | messages non indésirables acceptés sur 24 h glissantes, tous visiteurs confondus ; au-delà, quarantaine (`indesirable`, sans e-mail) | `20` | `1000` |
| `CONTACT_ALTCHA_MAX_NUMBER` | API | difficulté du défi ALTCHA (`GET /api/contact/challenge`) : borne du nombre à trouver ; une solution absente, invalide, expirée (20 min) ou déjà utilisée met le message en quarantaine | `50000` | `50000` |

`CONTACT_PROXY_SECRET` doit avoir **la même valeur** dans l'API et dans le front. Sans lui (absent d'un côté, ou différent), l'API ignore l'IP transmise et compte celle de la requête, c'est-à-dire celle du front : **tous les visiteurs partagent alors un seul quota**, et quelques envois suffisent à bloquer le formulaire pour tout le monde. Le quota des défis de preuve de travail (60 par heure) est alors lui aussi partagé par tous les visiteurs : une fois épuisé, chaque message part sans preuve, donc en quarantaine. `CONTACT_PROXY_SECRET` est donc obligatoire en production, dans le service `api` comme dans le service `web`, avec une vraie valeur aléatoire. Le front prend l'entrée la plus à droite de `X-Forwarded-For`, celle posée par l'unique proxy de confiance placé devant lui.

Cela suppose que le front n'est joignable qu'à travers exactement un reverse proxy, qui ajoute l'adresse de son interlocuteur à la fin de `X-Forwarded-For` (par exemple avec nginx : `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`). Next.js ne doit jamais être exposé directement : sinon un visiteur peut falsifier son IP et contourner la limite. Derrière un CDN, l'entrée la plus à droite est celle du CDN, donc tous les visiteurs partagent un seul quota : il faut alors utiliser l'en-tête d'IP cliente que fournit le CDN. Sans `X-Forwarded-For`, ou sans `CONTACT_PROXY_SECRET`, l'API utilise l'IP de la requête, c'est-à-dire celle du conteneur web : un seul quota pour tous.

Au-delà de la limite, l'API répond 429 et le visiteur lit « Trop de messages envoyés. Réessayez dans une heure. ». Un envoi dont le champ piège est rempli, ou envoyé moins de 3 secondes après l'affichage du formulaire, reçoit la même confirmation qu'un envoi réel, sans rien enregistrer ni envoyer.

#### Anti-spam

Un message suspect n'est pas refusé. Il est enregistré en quarantaine, au statut « Indésirable ». Il n'envoie aucun e-mail et ne compte pas dans le badge des non lus. Le visiteur voit la même confirmation que pour un message normal : un robot n'apprend rien.

Un message part en quarantaine dès qu'une de ces cinq règles s'applique :

1. **Balise** : l'objet ou le message contient une balise HTML (`<` suivi d'une lettre ou de `/`) ou du BBCode (`[url`, `[link`, sans tenir compte de la casse). Une adresse ou une URL entre chevrons, comme `<contact@societe.example>` ou `<https://example.com>`, n'est pas une balise.
2. **Liens** : le message contient au moins 2 URL (`http://`, `https://` ou `www.`). Une seule passe.
3. **Doublon** : le même message est déjà arrivé dans les 30 derniers jours. La comparaison ignore la casse, les espaces répétés et les espaces en bord de texte.
4. **Preuve de travail** : la preuve est absente, invalide, expirée ou déjà utilisée.
5. **Volume** : 20 messages non indésirables sont déjà arrivés sur les 24 dernières heures (`CONTACT_DAILY_LIMIT`). Le 21e et les suivants partent en quarantaine.

La preuve de travail est auto-hébergée. L'API fournit le défi (`GET /api/contact/challenge`, protocole ALTCHA) et vérifie la solution. Le widget `altcha` est un paquet npm servi par le site. Aucun service tiers, aucun CDN. Le widget est invisible : il calcule la preuve dès l'ouverture de la page, sans case à cocher. Il est rendu hors du formulaire et ne bloque jamais l'envoi : si la preuve n'est pas prête (calcul en cours, défi indisponible, navigateur sans `crypto.subtle`), le message part sans elle, en quarantaine. Un défi vaut 20 minutes et ne sert qu'une fois. Après chaque envoi, le formulaire en résout un nouveau.

Sans JavaScript, le formulaire fonctionne toujours. Mais le widget ne tourne pas, donc le message part sans preuve, en quarantaine. Jean le retrouve dans l'onglet « Indésirables ».

Pour récupérer un faux positif : dans l'admin, ouvrir l'onglet « Indésirables » (`/admin/messages?statut=indesirable`), ouvrir le message, puis cliquer « Ce n'est pas du spam ». Le message repasse « Non lu » dans l'onglet « Messages ». Le bouton « Marquer comme indésirable » fait l'inverse. Aucun e-mail n'est envoyé après coup.

Les indésirables sont purgés au bout de 30 jours, les autres messages au bout de 12 mois (voir « Image de production »).

Les 30 jours se comptent depuis la réception du message, pas depuis le changement de statut : un message marqué « indésirable » à la main, reçu il y a plus de 30 jours, est supprimé à la purge de la nuit suivante, sans retour possible.

Deux réglages, côté API :

- `CONTACT_ALTCHA_MAX_NUMBER` (`maxnumber` du défi, 50 000 par défaut) règle la difficulté. Le navigateur essaie en moyenne la moitié de ce nombre. Plus haut, un robot paie plus cher chaque envoi, mais un vieux téléphone attend plus longtemps. Si des visiteurs réels finissent en quarantaine (preuve pas prête au moment d'envoyer), baisser la valeur. Si le spam passe malgré tout, la monter, par exemple à 100 000.
- `CONTACT_DAILY_LIMIT` (20 par défaut) borne le volume quotidien. Au-delà, tout nouveau message part en quarantaine jusqu'à ce que la fenêtre de 24 h glisse. Si la vraie activité dépasse ce volume, monter la valeur.

En e2e, `CONTACT_DAILY_LIMIT` vaut 1000 pour que les envois répétés des tests ne déclenchent pas cette règle. La règle du doublon reste active : chaque scénario envoie un message de texte unique. Les scénarios avec JavaScript attendent que la preuve soit prête (champ caché `altcha` posé) avant d'envoyer.

Les solutions ALTCHA déjà utilisées sont retenues dans le cache local de l'API (pool `contact.altcha_replay`, 21 minutes) : le refus du rejeu suppose donc **une seule instance de l'API**. Pour en lancer plusieurs, il faudrait adosser ce pool à un stockage partagé, par exemple Redis.

### Dépendances PHP

Les dépendances sont installées à la construction de l'image et conservées dans le volume nommé `api_vendor`. Après une modification de `composer.lock`, les rafraîchir avec :

```bash
docker compose run --rm api composer install
# ou, depuis zéro
docker compose build api && docker compose down && docker volume rm <projet>_api_vendor
```

### Image de production

L'image `prod` (`docker build --target prod api`) n'embarque pas `api/.env`. `APP_SECRET`, `DATABASE_URL` et `CONTACT_PROXY_SECRET` **doivent** être injectés en variables d'environnement réelles ; si l'un d'eux manque, ou si `APP_SECRET` vaut encore la valeur de développement de `api/.env`, l'application refuse de démarrer.

La connexion est limitée à 5 tentatives par minute pour un même couple IP + e-mail, et à 20 tentatives par 15 minutes pour une même IP (une IPv6 compte pour son /64). L'IP est celle du visiteur, transmise par le front avec `CONTACT_PROXY_SECRET` (même valeur côté `api` et `web`). Sans ce secret, l'API ne verrait que l'IP du conteneur web, et la limite par IP deviendrait un verrou commun à tous : n'importe qui pourrait bloquer la connexion du propriétaire pendant 15 minutes. C'est pourquoi l'API refuse de démarrer en production sans `CONTACT_PROXY_SECRET`. Une connexion réussie remet les deux compteurs à zéro et rehache le mot de passe si les paramètres du hacheur ont changé.

L'image `prod` de l'API tourne sous l'utilisateur non root `app` (UID/GID 1000:1000) et écoute sur le port 8080. `var/media` (images envoyées) et `var/locks` (verrou du réencodage des images) lui appartiennent ; `var/media` doit en plus survivre aux déploiements : un volume nommé neuf reprend ce propriétaire, un dossier de l'hôte doit appartenir à 1000:1000. `api/.env.example` liste les variables de production, avec des valeurs fictives.

Les deux images ont un `HEALTHCHECK` (`docker compose ps` affiche `healthy`). L'API interroge `GET /api/health`, qui exécute `SELECT 1` : 200 `{"status":"ok"}`, ou 503 `{"status":"degraded"}` si la base ne répond pas. Le front interroge `/robots.txt`, une route qui ne dépend pas de l'API. Les images de base sont épinglées par digest, sans `apt-get upgrade` général : pour prendre des correctifs, on monte le digest. En attendant un digest corrigé, l'image de l'API met à jour les seuls paquets d'exécution signalés par Trivy et purge les en-têtes de compilation (voir le commentaire daté dans `api/Dockerfile`, à retirer ensuite).

Les messages de contact ne sont pas gardés plus de 12 mois, les indésirables pas plus de 30 jours : `app:contact:purge` les supprime. Les jetons expirés (sessions de 12 h) sont supprimés par `app:token:purge`, qui affiche `N jetons supprimés.` et sort avec le code 0 ; les jetons personnels, sans expiration, restent. Les deux tournent chaque nuit par le cron de l'hôte (un cron dans le conteneur n'hériterait pas de son environnement) : les lignes exactes sont dans `deploy/crontab.txt`, voir « Production ».

## Production

### Vue d'ensemble

Le site tourne sur le serveur partagé `archilan.fr`, dans `/home/debian/docker/Websites/jean-marius.fr-v2`. La stack Compose s'appelle `jean-marius-v2` : la base PostgreSQL, l'API et le front. Seul le front rejoint le réseau `traefik`, celui du Traefik partagé. D'autres projets tournent sur le même serveur et le même Traefik : ne touchez à rien d'autre.

Les fichiers viennent du dossier `deploy/` du dépôt :

| Fichier | Rôle |
| --- | --- |
| `compose.prod.yaml` | la stack, en préproduction (`preprod.jean-marius.fr`) |
| `compose.live.yaml` | s'ajoute après la bascule : l'apex, et les redirections de `www` et `preprod` |
| `.env.example` | modèle du `.env` du serveur |
| `jean-marius-deploy.sh`, `.service`, `.timer` | déploiement continu |
| `jean-marius-backup.sh`, `crontab.txt` | sauvegardes et purges quotidiennes |
| `switch.sh` | bascule entre le WordPress et le nouveau site |
| `tests/` | test de fumée du déploiement (CI, job `deploy-smoke`) |

Sauf `ssh` et `scp` (lancés depuis votre machine), toutes les commandes ci-dessous se lancent sur le serveur, depuis ce dossier. Pour viser la stack, elles utilisent toujours `-p jean-marius-v2`.

### Variables

Elles sont dans `.env` (droits `600`), jamais dans le dépôt. Modèle : `deploy/.env.example`.

| Variable | Service | Rôle | Secret |
| --- | --- | --- | --- |
| `JM_VERSION` | api, web | version déployée (`X.Y.Z`, sans « v »). Écrite par `jean-marius-deploy.sh` : ne pas la modifier à la main | non |
| `JM_LIVE` | scripts | `0` en préproduction, `1` après la bascule (écrite par `switch.sh`) | non |
| `JM_IMAGE_API`, `JM_IMAGE_WEB` | api, web | images GHCR | non |
| `JM_SUBNET` | réseau interne, api | sous-réseau du réseau interne, aussi proxys de confiance de l'API | non |
| `POSTGRES_DB`, `POSTGRES_USER` | database | nom de la base et de l'utilisateur | non |
| `POSTGRES_PASSWORD` | database | mot de passe de la base | oui |
| `DATABASE_URL` | api | connexion à la base ; contient le même mot de passe | oui |
| `APP_SECRET` | api | secret Symfony | oui |
| `CONTACT_PROXY_SECRET` | api **et** web | même valeur des deux côtés (voir « Page contact ») | oui |
| `MAILER_DSN` | api | transport SMTP ; contient le mot de passe SMTP | oui |
| `CONTACT_NOTIFY_FROM`, `CONTACT_NOTIFY_TO` | api | expéditeur et destinataire de la notification | non |
| `CONTACT_RATE_LIMIT`, `CONTACT_DAILY_LIMIT`, `CONTACT_ALTCHA_MAX_NUMBER` | api | limites anti-spam (voir « Anti-spam ») | non |
| `SITE_URL` | api, web | origine publique ; `switch.sh` la change | non |
| `SITE_INDEXABLE` | web | absente en préproduction ; `switch.sh` la met à `true` | non |

### Installation initiale

Avant de commencer, trois vérifications.

**1. Le sous-réseau est libre.** Le réseau interne utilise `172.31.250.0/24` (`JM_SUBNET`). Les réserves d'adresses par défaut de Docker incluent `172.31.0.0/16` : il faut vérifier qu'aucun réseau existant ne l'utilise.

```bash
docker network inspect $(docker network ls -q) --format '{{.Name}} {{range .IPAM.Config}}{{.Subnet}} {{end}}'
```

Si `172.31.250.0/24` apparaît, ou si un sous-réseau le recouvre, choisir un autre `JM_SUBNET` dans `.env`.

**2. Le volume des images envoyées.** Un volume `jm-media` neuf appartient à l'UID 1000 (l'utilisateur `app` de l'API) : rien à faire. S'il existe déjà, créé autrement, il faut le corriger une fois. Pour savoir s'il existe, `docker volume inspect jean-marius-v2_jm-media` : une erreur « no such volume » veut dire qu'il n'existe pas, donc rien à faire. S'il existe, le corriger par un conteneur jetable :

```bash
docker run --rm -v jean-marius-v2_jm-media:/media alpine chown -R 1000:1000 /media
```

**3. Les paquets GHCR sont publics** (voir « Images GHCR »). Sans cela, le serveur ne peut pas tirer les images.

Puis :

1. Créer le dossier et y copier `deploy/` (depuis le dépôt, sur votre machine) :

   ```bash
   ssh debian@archilan.fr mkdir -p /home/debian/docker/Websites/jean-marius.fr-v2
   scp -r deploy/. debian@archilan.fr:/home/debian/docker/Websites/jean-marius.fr-v2/
   ```

2. Sur le serveur, créer `.env` depuis le modèle et le protéger :

   ```bash
   cd /home/debian/docker/Websites/jean-marius.fr-v2
   chmod +x jean-marius-deploy.sh jean-marius-backup.sh switch.sh
   cp .env.example .env
   chmod 600 .env
   ```

3. Remplir `.env`.
   - Générer chaque secret avec `openssl rand -hex 32` : `APP_SECRET`, le mot de passe PostgreSQL (le même dans `POSTGRES_PASSWORD` et dans `DATABASE_URL`) et `CONTACT_PROXY_SECRET`. Le résultat est en hexadécimal : rien à encoder dans `DATABASE_URL`.
   - `CONTACT_PROXY_SECRET` est une seule valeur : compose la donne à l'api et au web.
   - `CONTACT_NOTIFY_FROM=no_reply@dyosis.com`, `CONTACT_NOTIFY_TO=jean.marius@dyosis.com`, `SITE_URL=https://preprod.jean-marius.fr`.
   - `MAILER_DSN=smtps://no_reply%40dyosis.com:<mot de passe encodé>@ssl0.ovh.net:465`. **Jean saisit lui-même le mot de passe SMTP.** L'agent ne le voit jamais. Pour l'encoder pour une URL, sans qu'il reste dans l'historique du shell :

     ```bash
     read -rs PW; printf '%s' "$PW" | python3 -c 'import urllib.parse,sys;print(urllib.parse.quote(sys.stdin.read(),safe=""))'; unset PW
     ```

     Ne tapez jamais le mot de passe dans la ligne de commande elle-même (par exemple en argument de `python3 -c`) : il resterait dans l'historique. Si c'est arrivé, supprimez la ligne avec `history -d <numéro>`.

4. Faire la première installation, en préproduction. Voir d'abord ce que le script ferait, puis le lancer. Il tire les images de la dernière release, démarre la base, la sauvegarde, joue les migrations et attend que tout soit sain :

   ```bash
   ./jean-marius-deploy.sh --dry-run
   ./jean-marius-deploy.sh
   ```

   Vérifier ensuite `https://preprod.jean-marius.fr` (certificat valide, `/robots.txt` contient `Disallow: /`).

5. Créer les comptes, par `exec api`. **Jean tape lui-même son mot de passe** :

   ```bash
   read -rs PW; printf '%s' "$PW" | docker compose -p jean-marius-v2 -f compose.prod.yaml exec -T api php bin/console app:account:create jean.marius@dyosis.com owner --password-stdin; unset PW
   ```

   Puis le compte de l'agent (mot de passe demandé de façon masquée, 16 caractères minimum) :

   ```bash
   docker compose -p jean-marius-v2 -f compose.prod.yaml exec api php bin/console app:account:create <email-agent> agent
   ```

   Pas de jeton en production : l'API n'est pas exposée, l'agent travaille par l'admin. Un jeton (`app:token:issue`) ne sera émis que si l'accès à l'API est ouvert un jour.

6. Installer le timer de déploiement et le cron (sauvegardes et purges) :

   ```bash
   sudo cp jean-marius-deploy.service jean-marius-deploy.timer /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now jean-marius-deploy.timer
   crontab -e   # coller le contenu de crontab.txt
   ```

   Les sorties du cron vont dans journald : `journalctl -t jean-marius-cron`.

### Déploiement continu

Chaque fusion sur `main` qui passe la CI publie deux images sur GHCR et une release GitHub `vX.Y.Z`. git-cliff (`cliff.toml`) calcule la version depuis les commits : `feat` monte la mineure, `fix` le correctif, un changement incompatible la majeure.

Le timer lance `jean-marius-deploy.sh` toutes les 15 minutes, de 9 h à 22 h. Le script lit la dernière release. S'il y a une version plus récente, il tire les images, sauvegarde la base, joue les migrations, relance api et web, puis attend jusqu'à 5 minutes qu'ils soient sains. Si la santé échoue, il remet l'ancienne version.

- **Voir sans rien changer :** `./jean-marius-deploy.sh --dry-run`.
- **Journaux :** `journalctl -u jean-marius-deploy`.
- **`.deploy-state`** contient `deployed=X.Y.Z` : la version déployée et vérifiée.
- **`.deploy-failed`** contient une version qui a échoué et est revenue en arrière. Elle est ignorée (sinon le timer la retenterait toutes les 15 minutes). Une release plus récente la remplace. Pour la retenter : `./jean-marius-deploy.sh --retry-failed`.
- **Version majeure** (par exemple de `0.x` à `1.0`) : le timer la refuse et le journal affiche `REFUS`. Elle se lance à la main, avec la même procédure (sauvegarde, migrations, santé, retour arrière) : `./jean-marius-deploy.sh --allow-major`.
- **Ne pas modifier `JM_VERSION` à la main dans `.env`.** Au passage suivant, le script la voit différente de `.deploy-state` et remet la version déployée. Le script n'a pas d'option pour figer une version. Pour ne pas déployer une release précise, écrire sa version dans `.deploy-failed` : elle sera ignorée (`echo X.Y.Z > .deploy-failed`). Pour revenir à un état antérieur, publier une nouvelle release qui annule le changement : le script refuse de déployer une version plus ancienne que celle en place.

**Arrêter des conteneurs à la main.** Le déploiement relance api et web s'ils sont arrêtés (c'est la « reprise »). Pour les garder arrêtés, par exemple pendant une restauration, arrêter d'abord le timer, puis le relancer à la fin. Arrêter le timer n'arrête pas un déploiement déjà en cours : attendre que `systemctl is-active jean-marius-deploy.service` réponde `inactive`. Un déploiement en cours tient le verrou `.deploy.lock` (la bascule le refuse aussi) :

```bash
sudo systemctl stop jean-marius-deploy.timer
systemctl is-active jean-marius-deploy.service   # attendre « inactive »
# ... intervention ...
sudo systemctl start jean-marius-deploy.timer
```

### Images GHCR

À faire **une seule fois, après la première fusion** (la première release crée les deux paquets, privés par défaut) :

1. Sur GitHub, ouvrir le paquet `jean-marius.fr-api`, puis « Package settings », « Change visibility », « Public ».
2. Faire de même pour `jean-marius.fr-web`.
3. Ajouter `deploy-smoke` aux contrôles obligatoires de la branche `main` (Settings, Branches, règle de `main`, « Require status checks to pass »).

### Bascule et retour arrière

`switch.sh` arrête le WordPress (`docker compose stop`, volumes intacts) et démarre le nouveau site sur l'apex. Il ne modifie jamais rien dans le dossier du WordPress. Pour voir ce qu'il ferait : `./switch.sh --to-new --dry-run`.

**Avant la bascule, vérifier la politique de redémarrage des conteneurs du WordPress :**

```bash
docker ps -a --format '{{.Names}}' | grep -i wordpress   # repérer les conteneurs
docker inspect --format '{{.Name}} {{.HostConfig.RestartPolicy.Name}}' <conteneur>
```

Vérifier aussi le projet compose du WordPress, en lecture seule (valeur attendue : `jean-mariusfr`, le nom que Docker Compose v2 tire du dossier `jean-marius.fr`) :

```bash
docker inspect --format '{{index .Config.Labels "com.docker.compose.project"}}' <conteneur>
```

S'il affiche autre chose (par exemple `jeanmariusfr`, le nom que donnait l'ancien `docker-compose` v1), lancer `switch.sh` avec `JM_WORDPRESS_PROJECT=<valeur lue>`. Sinon `docker compose stop` ne viserait aucun conteneur. `switch.sh` le verrait (il cherche aussi les conteneurs par leur dossier d'origine) et annulerait la bascule.

Le routeur du nouveau site (`jm-web`) a la priorité 1000 : si le WordPress redémarre (reboot du serveur, politique `always`), c'est quand même `jm-web` qui répond sur l'apex. Mais il vaut mieux savoir que le WordPress peut revenir. Et `switch.sh` annule la bascule si un conteneur du WordPress tourne encore après l'arrêt.

```bash
./switch.sh --to-new
```

Vérifications après la bascule :

1. `https://jean-marius.fr` sert le nouveau site.
2. `https://www.jean-marius.fr` et `https://preprod.jean-marius.fr` répondent en 301 vers l'apex (`curl -sI`).
3. `https://jean-marius.fr/robots.txt` autorise l'indexation et donne l'adresse de `sitemap.xml`.
4. Les anciennes URL WordPress répondent en 301 (voir « Reprise du WordPress »).
5. Le formulaire de contact envoie un message, et Jean reçoit l'e-mail.

Retour arrière : `./switch.sh --to-wordpress`. Le WordPress redémarre en dernier, le nouveau site repasse en préproduction. Mêmes vérifications, dans l'autre sens.

### Sauvegardes et disque

Le cron lance `jean-marius-backup.sh` chaque jour à 3 h 30. Il écrit dans `backups/` :

- `jm-<date>-quotidien.dump` : la base (`pg_dump -Fc`) ;
- `jm-<date>-media.tar.gz` : les images envoyées ;
- `jm-<date>-avant-<version>.dump` : la base, avant chaque déploiement (écrit par `jean-marius-deploy.sh`).

Elles sont gardées **14 jours**, puis purgées. L'archive des images grossit avec les envois : surveiller le disque (`du -sh backups`, `df -h`).

**Aucune copie n'est faite hors du serveur.** Si le serveur disparaît, les sauvegardes disparaissent avec. Jean devrait copier `backups/` ailleurs de temps en temps :

```bash
scp -r debian@archilan.fr:/home/debian/docker/Websites/jean-marius.fr-v2/backups ./sauvegardes-jean-marius
```

### Restaurer une sauvegarde

Les migrations ne sont **pas** annulées automatiquement : un retour arrière du déploiement ne remet que les images. Si une version a joué une migration incompatible avec la précédente, il faut restaurer la base depuis `backups/jm-<date>-avant-<version>.dump`. Deux cas.

- **Après un retour arrière automatique** (le journal affiche `ÉCHEC`, et `.deploy-failed` existe) : les images sont déjà celles de l'ancienne version. Restaurer la base d'avant la tentative suffit, tout est cohérent. `.deploy-failed` est déjà posé : il n'y a rien à écrire.
- **Après un déploiement réussi, mais mauvais** : les images en place sont celles de la nouvelle version, alors que la base restaurée serait l'ancienne. Ne restaurer qu'en dernier recours.
  1. Publier d'abord une release de correction : `git revert` du changement sur `main`, puis fusion. La CI publie une version supérieure (un correctif de plus), et le timer la déploie.
  2. Ne restaurer la base que si une migration a rendu les données incompatibles. Voir la procédure ci-dessous, avec l'étape 4.
  3. Ne jamais modifier `JM_VERSION` à la main.

1. Arrêter le timer, puis api et web :

   ```bash
   sudo systemctl stop jean-marius-deploy.timer
   docker compose -p jean-marius-v2 -f compose.prod.yaml stop api web
   ```

2. Restaurer la base sur une base recréée. La base est supprimée puis recréée vide, dans le même `exec`, avant `pg_restore` : un simple `pg_restore --clean` laisserait les tables créées par la migration annulée, et le déploiement suivant échouerait sur leur `CREATE TABLE`. Le fichier est lu par `pg_restore` à travers le conteneur de la base :

   ```bash
   docker compose -p jean-marius-v2 -f compose.prod.yaml exec -T database sh -c 'dropdb -U "$POSTGRES_USER" --force "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB" && pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --exit-on-error' < backups/jm-<date>-<type>.dump
   ```

   Ne pas restaurer vers 3 h 30 : la sauvegarde quotidienne échoue si api est arrêtée (elle archive les images par le conteneur api).

3. Si besoin, restaurer les images (api doit tourner pour cela). L'extraction écrase les fichiers de l'archive mais ne supprime rien : les images ajoutées après la sauvegarde restent.

   ```bash
   docker compose -p jean-marius-v2 -f compose.prod.yaml start api
   docker compose -p jean-marius-v2 -f compose.prod.yaml exec -T api tar -C /app/var -xzf - < backups/jm-<date>-media.tar.gz
   ```

4. Relancer api et web, puis le timer. Après un retour arrière automatique, `.deploy-failed` est déjà posé : passer directement aux deux commandes de relance. Sinon, écrire d'abord dans `.deploy-failed` la version mauvaise (celle qui est en place avant la restauration), pour que le timer ne la redéploie pas :

   ```bash
   echo X.Y.Z > .deploy-failed   # X.Y.Z : la version mauvaise, seulement si le fichier n'existe pas déjà
   docker compose -p jean-marius-v2 -f compose.prod.yaml start api web
   sudo systemctl start jean-marius-deploy.timer
   ```

Utiliser `start` et non `up -d` : après la bascule, `up -d` sans `compose.live.yaml` recréerait le front avec les routeurs de préproduction.

### Search Console

Une fois le site basculé :

1. Ouvrir <https://search.google.com/search-console> et cliquer sur « Ajouter une propriété ».
2. Soit « Domaine » : saisir `jean-marius.fr`, copier l'enregistrement TXT proposé, puis l'ajouter chez OVH (Web Cloud, Noms de domaine, `jean-marius.fr`, onglet « Zone DNS », « Ajouter une entrée », type TXT, sous-domaine vide). Attendre la propagation, puis cliquer sur « Valider ».
3. Soit « Préfixe d'URL » : saisir `https://jean-marius.fr` et choisir une des méthodes de validation proposées.
4. Dans « Sitemaps », envoyer `https://jean-marius.fr/sitemap.xml`.

### Ordre de mise en service

1. Installer la préproduction et créer les comptes (« Installation initiale »).
2. L'agent ressaisit les 3 contenus repris (« Reprise du WordPress »).
3. Jean saisit les textes légaux dans l'admin.
4. Jean valide le site sur son téléphone et son ordinateur.
5. Vérifier la politique de redémarrage du WordPress (« Bascule et retour arrière »).
6. `./switch.sh --to-new`.
7. Faire les vérifications d'après-bascule.
8. Ajouter le site à Search Console et envoyer le sitemap.

## Référencement

Deux variables du front pilotent le référencement. Elles sont lues par le serveur à l'exécution, jamais figées à la construction de l'image.

| Variable | Rôle | Développement et e2e | Production |
| --- | --- | --- | --- |
| `SITE_URL` | Origine publique du site. Elle sert aux URL canoniques, au sitemap, à `robots.txt`, au JSON-LD et aux images de partage. | `http://localhost:3000` | `https://jean-marius.fr`, **obligatoire** |
| `SITE_INDEXABLE` | Invite les moteurs à indexer le site, seulement si elle vaut exactement `true`. | absente | `true` |

En production, une `SITE_URL` absente ou invalide lève une erreur, et le front refuse de démarrer. C'est voulu : de mauvaises URL canoniques coûtent plus cher qu'une erreur visible.

`SITE_INDEXABLE=true` ne se met **qu'en production**. Partout ailleurs, la variable reste absente. Chaque page porte alors `<meta name="robots" content="noindex, nofollow">`, et `robots.txt` contient `Disallow: /`. Une préproduction ne peut donc pas être indexée par erreur. L'administration porte toujours `noindex`.

- **`/robots.txt`** dit aux moteurs ce qu'ils peuvent explorer. Il donne aussi l'adresse du sitemap, `<SITE_URL>/sitemap.xml`.
- **`/sitemap.xml`** liste les pages fixes, les articles publiés, les études de cas en ligne et les catégories. Il ne montre jamais un brouillon ni une étude de cas masquée. Il est construit à chaque demande, à partir de l'API. Si l'API ne répond pas, il renvoie une erreur 500 plutôt qu'une liste incomplète.

### Anciennes URL

Les anciennes URL du WordPress répondent par une redirection 301, en un seul saut. La table vit dans `web/src/features/seo/legacyRedirects.ts`, et `next.config.ts` l'applique.

Pour ajouter une ancienne URL :

1. Ajouter la paire `[source, destination]` dans `LEGACY_URLS`. La source s'écrit sans barre finale : la version avec barre est acceptée d'office.
2. Lancer `cd web && pnpm test`. Les tests unitaires vérifient la table.
3. Lancer `pnpm e2e` sur la stack e2e. `e2e/seo.spec.ts` importe la même table et vérifie chaque entrée, avec et sans barre finale.

Une règle générique (un motif comme `/page/:n`) ne va pas dans `LEGACY_URLS` mais dans les motifs du même fichier. Elle reste avant la dernière règle, qui retire la barre finale de toute autre URL.

## Reprise du WordPress

Cette procédure se fait au plan 6, **avant** la bascule DNS. Les textes à reprendre n'existent qu'à un seul endroit : le WordPress actuel. Aucun texte n'est copié dans ce dépôt.

1. L'agent crée en **brouillon**, avec ces slugs exacts :
   - l'étude de cas `odin` ;
   - l'article `responsabilite-technique-sans-pouvoir-decisionnel` ;
   - l'article `archilan`.
2. Il téléverse leurs images dans les médias du site.
3. Il retravaille le texte de l'article ArchiLAN.
4. Jean relit et publie.
5. On vérifie chaque ancienne URL avec `curl -sI`. On attend une 301 vers la bonne destination, puis une 200 sur la destination :

   ```bash
   curl -sI https://jean-marius.fr/2026/04/18/odin/
   curl -sI https://jean-marius.fr/realisations/odin
   ```

Les 5 autres articles du WordPress ne sont pas repris. Leurs URL redirigent vers une page proche.

| Ancienne URL | Destination |
| --- | --- |
| `/2026/04/18/odin/` | `/realisations/odin` |
| `/2026/02/23/responsabilite-technique-sans-pouvoir-decisionnel/` | `/articles/responsabilite-technique-sans-pouvoir-decisionnel` |
| `/2025/03/11/archilan/` | `/articles/archilan` |
| `/2025/03/11/discord-bot-template/` | `/articles` |
| `/2025/01/11/ma-certification-symfony/` | `/a-propos` |
| `/2025/01/03/quest-ce-que-le-randomizer-multi-world/` | `/articles/archilan` |
| `/2024/12/23/formation-sur-la-programmation-orientee-objet-en-python/` | `/offre` |
| `/2024/12/18/infrastructure-devops-cle-en-main/` | `/realisations` |

Tant que les trois contenus repris ne sont pas publiés, leur destination répond 404. Il ne faut donc pas basculer le DNS avant l'étape 4.

## Quality gates

Le workflow `.github/workflows/ci.yml` (déclenché sur chaque pull request et sur chaque push vers `main`) est composé de jobs indépendants. Chacun est une gate bloquante : ses noms sont ceux à déclarer comme _required status checks_ dans la protection de la branche `main`. Le workflow n'utilise aucun secret, les pull requests de forks tournent donc sans accès à des secrets.

| Job             | Ce qu'il bloque                                                                                                             | Équivalent local                                                                                                           |
| --------------- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `api-static`    | PHPStan (niveau max), Deptrac (frontières DDD), Rector (dry-run), php-cs-fixer, schéma Doctrine, démarrage du noyau en prod | `docker compose run --rm api composer <script>` avec `qa:phpstan`, `qa:deptrac`, `qa:rector`, `qa:cs`, `qa:doctrine`, `qa:prod-boot`|
| `api-tests`     | Tests PHPUnit (paratest) et couverture de lignes ≥ 90 % sur `Domain` et `Application` ; rapport JUnit publié en artefact   | `docker compose run --rm api composer qa:tests` puis `composer qa:coverage`                                                |
| `api-infection` | Mutation testing, MSI ≥ 85 % sur `Domain`                                                                                   | `docker compose run --rm api composer qa:infection`                                                                        |
| `web-static`    | ESLint, TypeScript, Prettier                                                                                                | `cd web && pnpm lint && pnpm typecheck && pnpm format:check`                                                               |
| `web-tests`     | Tests Vitest                                                                                                                | `cd web && pnpm test`                                                                                                      |
| `contract`      | `api/openapi.json` à jour, puis types du front synchronisés avec ce contrat                                                 | `docker compose run --rm api composer qa:openapi` puis `cd web && pnpm qa:api`                                             |
| `commitlint`    | Messages de commit non conformes à Conventional Commits (commits de la PR, de `base.sha` à `head.sha`)                      | `pnpm install && pnpm exec commitlint --from origin/main --to HEAD`                                                        |
| `security`      | `composer audit`, `pnpm audit --audit-level high`, secrets dans les commits de la PR (gitleaks)                                     | `composer qa:audit` (dans `api`), `cd web && pnpm audit --audit-level high`, gitleaks avec `.gitleaks.toml`                |
| `images`        | Construction des images `api` et `web` en cible `prod` ; vulnérabilités HIGH/CRITICAL corrigeables (Trivy)                  | `docker build --target prod api` et `docker build --target prod web`, puis `trivy image <image>`                           |
| `e2e`           | Parcours Playwright (mobile et desktop) et seuils Lighthouse CI sur la stack complète                                       | voir ci-dessous                                                                                                            |

Les gates du back et du front s'enchaînent aussi en une commande : `docker compose run --rm api composer qa` (dans cet ordre : phpstan, deptrac, rector, cs, openapi, tests, couverture, infection, audit, doctrine, démarrage prod) et `cd web && pnpm qa`.

Particularités :

- **Dépôt personnel et gitleaks** : `gitleaks/gitleaks-action` n'exige de licence (`GITLEAKS_LICENSE`) que pour les comptes _organization_. Ce dépôt étant sous un compte personnel, aucune n'est configurée. `.gitleaks.toml` étend les règles par défaut et n'autorise qu'un seul cas précis : le mot de passe des comptes e2e jetables, dans les deux fichiers qui le portent.
- **Scan complet de l'historique** : la gate `security` ne scanne que les commits de la PR (ou du push). Un workflow séparé, `gitleaks-full.yml`, scanne tout l'historique chaque semaine (`schedule`, aussi lançable à la main). Il ne tourne pas sur les PR et ne fait donc pas partie des required status checks.
- **Actions épinglées** : toutes les actions tierces sont référencées par SHA de commit (version en commentaire) ; Dependabot les met à jour chaque semaine, avec les dépendances Composer, npm et Docker.
- **Commits** : le format est Conventional Commits (`commitlint.config.mjs`, dépendances dans le `package.json` racine). Sur un push vers `main`, la gate n'est pas rejouée : les commits ont déjà été contrôlés dans leur pull request.

### Tests de bout en bout et Lighthouse

`pnpm e2e` (Playwright) et `pnpm lhci` (Lighthouse CI) ciblent **la stack e2e sur `http://localhost:3000`**, pas un serveur de développement. Il faut donc la démarrer d'abord, avec `--wait` pour attendre les healthchecks :

```bash
docker compose -f compose.yaml -f compose.e2e.yaml up -d --build --wait
cd web
pnpm exec playwright install chromium   # une fois
pnpm e2e
cd ..
SITE_INDEXABLE=true docker compose -f compose.yaml -f compose.e2e.yaml up -d --wait web
cd web
pnpm lhci
cd ..
docker compose -f compose.yaml -f compose.e2e.yaml down -v
```

Playwright vérifie le réglage par défaut : pages en `noindex` et `robots.txt` fermé. Lighthouse audite, lui, le réglage de production. Sans `SITE_INDEXABLE=true`, son audit « page indexable » échoue et le score SEO tombe sous le seuil. Seul le front est relancé ; la base et son contenu restent. Pour repasser `pnpm e2e` ensuite, relancer le front sans la variable : `docker compose -f compose.yaml -f compose.e2e.yaml up -d --wait web`.

Si le port 3000 est occupé : `WEB_PORT=3100` au démarrage de la stack, puis `E2E_BASE_URL=http://localhost:3100 pnpm e2e` et, pour Lighthouse, une option `--collect.url=` par page de `lighthouserc.json`, avec le port changé :

```bash
pnpm lhci --collect.url=http://localhost:3100/ \
  --collect.url=http://localhost:3100/offre \
  --collect.url=http://localhost:3100/articles \
  --collect.url=http://localhost:3100/articles/article-de-demonstration \
  --collect.url=http://localhost:3100/contact
```

Si le port 5499 de la base e2e est occupé : `DB_PORT=5433` au démarrage. La boîte Mailpit de la stack e2e écoute sur le port hôte 8026 (8025 est souvent pris par une autre boîte de développement) ; les scénarios du contact y lisent les notifications (`GET /api/v1/messages`). Autre port : `MAILPIT_PORT=<port>` au démarrage de la stack **et** pour `pnpm e2e` (ou `E2E_MAILPIT_URL=http://localhost:<port>`).

La stack e2e est un projet Compose distinct (`name: jean-marius-e2e` dans `compose.e2e.yaml`) : son `down -v` ne supprime que ses propres conteneurs et volumes, jamais la base ni les volumes de la stack de développement. Les deux stacks publient les mêmes ports hôte (8080, 3000) : arrêter celle de développement (`docker compose stop`) avant de lancer la stack e2e.

La base e2e est jetable (tmpfs) et l'API tourne en `APP_ENV=test` ; ne jamais y lancer `composer qa`, qui partage ses données de test avec elle.

Au démarrage, l'API e2e crée ses comptes jetables (`app:e2e:seed`), le contenu de démonstration du blog (`app:e2e:seed-blog` : une catégorie, un article publié dont le slug a changé et un brouillon jamais publié), celui des pages (`app:e2e:seed-pages` : l'accueil de la maquette validée, avec l'étude de cas publiée « archilan.fr » mise en avant, un contenu court pour Offre, À propos et Réalisations, et deux avis de démonstration dont un affiché), que Lighthouse audite aussi, puis deux messages de contact fictifs, l'un lu, l'autre non lu (`app:e2e:seed-contact`, adresses en `@e2e.test`). Les quatre commandes refusent de tourner hors `APP_ENV=test` et, relancées, ne recréent rien. Les scénarios Playwright préparent chacun leurs propres articles, études de cas et avis par l'API (port 8080, ou `E2E_API_URL`) ou l'administration, avec des slugs et des textes uniques, et les suppriment à la fin (réussite ou échec) ; une page qu'ils modifient est remise dans l'état lu avant le test, et les messages de contact qu'ils envoient (objet unique) sont supprimés. Ils ne dépendent ni de leur ordre ni d'une exécution précédente, et une stack réutilisée retrouve le contenu semé.

La stack e2e limite le formulaire de contact à 3 envois par heure et par IP (`CONTACT_RATE_LIMIT=3`) pour tester le refus du quatrième. Chaque scénario du contact se présente avec sa propre IP (en-tête `X-Forwarded-For`, différent par projet et par test) : il n'épuise pas le quota des autres, et les projets `mobile` et `desktop` ne se gênent pas. Comme un vrai visiteur, chaque scénario attend que le jeton du formulaire ait plus de 3 secondes avant d'envoyer. Cette attente se mesure aussi en temps réel côté hôte : sous Docker Desktop (Windows), l'horloge des conteneurs peut avoir jusqu'à 2 secondes de retard sur celle de l'hôte.

## Piloter le site avec un agent

Le site est pensé pour être administré par un agent IA (navigateur ou API) sous le contrôle du propriétaire. L'agent a son propre compte, de rôle `agent`, distinct de celui du propriétaire.

1. **Créer le compte agent** (le mot de passe est demandé de façon masquée, 16 caractères minimum) :

   ```bash
   docker compose run --rm api php bin/console app:account:create <email> agent
   ```

2. **Émettre un jeton personnel** pour l'accès à l'API (en-tête `Authorization: Bearer <jeton>`). Il est affiché une seule fois, avec son identifiant ; seule son empreinte est stockée. Les jetons personnels sont réservés au compte agent : la commande refuse le compte propriétaire (qui s'authentifie par session) :

   ```bash
   docker compose run --rm api php bin/console app:token:issue <email> <nom-du-jeton>
   ```

3. **Révoquer un jeton** à partir de l'identifiant affiché à l'émission :

   ```bash
   docker compose run --rm api php bin/console app:token:revoke <identifiant-du-jeton>
   ```

4. **Profil Chrome dédié** : pour qu'un agent pilote l'administration (`/admin`) dans un navigateur, créer un profil Chrome réservé à cet usage et s'y connecter avec le compte agent. Ne jamais utiliser le profil, la session ni les mots de passe enregistrés du propriétaire : l'agent ne doit voir et pouvoir faire que ce que son rôle autorise.

Toute action d'un agent est enregistrée dans le journal d'audit, avec l'acteur et le moment de l'action.

### Ce que l'agent peut faire

- écrire et modifier des brouillons d'articles, les envoyer en relecture ou les renvoyer en brouillon ;
- publier un article **pas encore en ligne**, seulement si le propriétaire a coché « L'agent peut publier directement » dans `/admin/reglages` (désactivé par défaut) ;
- proposer des modifications sur un article **déjà en ligne** : elles deviennent une révision en attente, et la page publique ne change pas tant que le propriétaire ne l'a pas validée. Le réglage ci-dessus n'y change rien ;
- créer des catégories ;
- téléverser des images de couverture (JPEG, PNG ou WebP, 5 Mo et 24 mégapixels maximum). Chaque image est réencodée à l'envoi : ses métadonnées (EXIF, coordonnées GPS, XMP, commentaires) sont supprimées et ne sont jamais publiées ; l'orientation d'une photo de téléphone est appliquée avant ;
- mettre à jour la disponibilité affichée sur l'accueil.

### Ce que seul le propriétaire peut faire

Dépublier ou supprimer un article, valider ou rejeter une révision, changer les réglages, renommer ou supprimer une catégorie. L'API refuse ces actions au compte agent (403, « Action réservée au compte de Jean. ») et l'administration ne les lui propose pas.

**L'agent n'a aucun accès aux messages de contact.** Ils contiennent les données personnelles des visiteurs : liste, détail, compteur des non lus, changement de statut et suppression (`/api/admin/contact-messages*`) lui répondent 403 (`{"error": "forbidden"}`, « Action réservée au compte de Jean. »), et l'administration ne lui montre ni le lien « Messages » ni le badge. Seul Jean lit les messages dans `/admin/messages`, les marque « Lu » ou « Traité » et les supprime.

### Par l'API

Le contrat complet est dans [`api/openapi.json`](api/openapi.json), versionné et vérifié en CI (aucune page de documentation n'est servie par l'API). Les routes d'administration sont sous `/api/admin/` et attendent l'en-tête `Authorization: Bearer <jeton>` :

| Méthode et route | Rôle |
| --- | --- |
| `GET /api/admin/articles` | liste, filtrable par `?status=` (`draft`, `in_review`, `published`, `unpublished`) |
| `POST /api/admin/articles` | crée un brouillon (201) |
| `GET /api/admin/articles/{id}` | lit un article, sa `version` et sa révision en attente |
| `PUT /api/admin/articles/{id}` | modifie : `{"version": n, "changes": {…}}` |
| `POST /api/admin/articles/{id}/submit-for-review` | envoie en relecture : `{"version": n}` |
| `POST /api/admin/articles/{id}/back-to-draft` | renvoie en brouillon : `{"version": n}` |
| `POST /api/admin/articles/{id}/publish` | publie (si le réglage l'autorise) : `{"version": n}` |
| `GET` / `POST /api/admin/categories` | liste ou crée une catégorie : `{"name": "…"}` |
| `POST /api/admin/media` | téléverse une image (multipart, champ `file`) |
| `PUT /api/admin/availability` | change la disponibilité affichée sur l'accueil |

Exemple minimal (le jeton est un exemple, à remplacer par celui émis plus haut) :

```bash
TOKEN='<jeton-personnel-de-l-agent>'

# Brouillon : seul le titre est obligatoire à ce stade.
curl -sS -X POST http://localhost:8080/api/admin/articles \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"title": "Mon article", "description": "En une phrase.", "body": "## Introduction\n\nTexte en Markdown."}'

# Modification : renvoyer la version lue (ici 1), puis envoyer en relecture.
curl -sS -X PUT http://localhost:8080/api/admin/articles/<id> \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"version": 1, "changes": {"categoryId": "<id-de-categorie>"}}'
curl -sS -X POST http://localhost:8080/api/admin/articles/<id>/submit-for-review \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"version": 2}'
```

La réponse d'un `PUT` indique son effet dans `outcome` : `applied` (appliquée), `revision_saved` (article en ligne : révision en attente de validation) ou `unchanged` (rien de nouveau).

### Versions et conflits (409)

Chaque écriture sur un article (modification, envoi en relecture, publication…) porte la `version` lue juste avant. Si l'article a changé entre-temps (autre onglet, autre compte), l'API répond **409** (`{"error": "conflict"}`) et n'écrit rien. Il faut alors relire l'article (`GET`), reporter sa modification sur ce nouvel état, et renvoyer avec la nouvelle version ; jamais de nouvel essai à l'aveugle avec une version devinée. Dans l'administration, le même cas affiche « Le contenu a été modifié entre-temps. Rechargez la page. ».

Le compte de Jean ne propose pas de révision (`asRevision: true`) par-dessus une révision déjà en attente : l'API répond **409** `{"error": "revision_pending", "message": "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord."}`. Il l'approuve ou la refuse d'abord. Les textes sont comparés fins de ligne ramenées à LF : renvoyer un texte inchangé en CRLF donne `unchanged`.

Les catégories (renommage, suppression) et les réglages ne portent pas de version : la dernière écriture l'emporte. Ces actions sont réservées au propriétaire, en pratique seul à écrire.

### Dans le navigateur

L'administration n'ouvre **aucune boîte de dialogue** (`alert`, `confirm`, `prompt`) : un agent qui pilote Chrome y resterait bloqué. Les confirmations sont dans la page (« Supprimer », puis « Confirmer la suppression ») et chaque résultat s'affiche dans une zone `role="status"` (succès) ou `role="alert"` (erreur). Les boutons d'envoi restent désactivés tant que la page n'est pas prête.

## Piloter les pages avec un agent

Les pages fixes du site sont `accueil` (`/`), `offre` (`/offre`), `a-propos` (`/a-propos`), `realisations` (`/realisations`), `contact` (`/contact`) et `mentions-legales` (`/mentions-legales`). Chacune est une liste ordonnée de **blocs typés**, toujours en ligne : il n'y a rien à publier.

- **`contact`** : les blocs (par exemple une accroche et un texte d'introduction) s'affichent en tête. Le formulaire, la phrase sur les données, la disponibilité et les liens Malt et LinkedIn viennent toujours ensuite : ce ne sont pas des blocs, ils ne se modifient pas par l'API. Vide, la page montre le titre « Contact », puis le formulaire.
- **`mentions-legales`** : liée dans le pied de page. Les textes légaux sont **saisis par Jean** dans l'admin et ne sont **jamais versionnés** dans ce dépôt (ni seed, ni fixture, ni exemple) ; un agent peut proposer une mise en forme en révision, jamais inventer ces mentions. Vide, la page indique que les mentions sont en cours de rédaction.

| Méthode et route | Rôle |
| --- | --- |
| `GET /api/admin/pages` | liste des pages, avec leur révision en attente éventuelle |
| `GET /api/admin/pages/{key}` | lit une page : `version`, `content` (en ligne) et `pendingRevision` |
| `PUT /api/admin/pages/{key}` | modifie : `{"version": n, "changes": {"seoTitle": …, "description": …, "blocks": […]}}` |
| `POST /api/admin/pages/{key}/revision/approve` | valide la révision : `{"version": n}` (Jean seul) |
| `POST /api/admin/pages/{key}/revision/reject` | rejette la révision : `{"version": n}` (Jean seul) |

**Toute modification de l'agent est une révision.** Un `PUT` de l'agent répond `"outcome": "revision_saved"` : la page publique ne change pas tant que Jean n'a pas validé la révision. Il n'y a qu'une révision en attente par page ; l'agent la modifie en repartant de `pendingRevision.content` (ou de `content` s'il n'y en a pas), et revenir exactement au contenu en ligne la retire (`unchanged`). Le réglage « L'agent peut publier directement » ne concerne que les articles et les études de cas pas encore en ligne, jamais les pages.

Règles d'écriture :

- `version` est celle lue juste avant (409 sinon, comme pour les articles) ; seuls les champs présents dans `changes` changent ;
- `blocks` remplace **toute** la liste : renvoyer tous les blocs, dans l'ordre voulu, avec leurs `id`. Déplacer un bloc, c'est changer l'ordre ; le supprimer, l'omettre ; en ajouter un, lui donner un nouvel UUID en minuscules ;
- l'`id` d'un bloc est aussi l'ancre de sa section (`/#<id>`) : le garder quand le bloc change ;
- l'accroche (`hero`) est le premier bloc, une seule fois ; 30 blocs au plus ;
- un champ facultatif accepte `null`, qui le vide ; un champ inconnu ou mal typé donne « Valeur invalide. » sur son chemin (`blocks[2].items[0].title`), un type inconnu « Type de bloc inconnu. » ;
- les liens (`href`) sont un chemin du site (`/…` ou `#…`), une adresse `https://…` ou `mailto:…` ; sinon 422, « Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:. ».

```bash
TOKEN='<jeton-personnel-de-l-agent>'
curl -sS http://localhost:8080/api/admin/pages/offre -H "Authorization: Bearer $TOKEN"
curl -sS -X PUT http://localhost:8080/api/admin/pages/offre \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"version": 4, "changes": {"blocks": [ … tous les blocs, dans l ordre … ]}}'
```

### Format des blocs

Un exemple par type, chacun valide tel quel (remplacer seulement les identifiants entre chevrons). Les champs à `null` sont facultatifs.

`hero`, l'accroche (titre 160 caractères, texte 400, bio en Markdown 300). `portrait` vaut `null` ou `{"mediaId": "<id-d-une-image-envoyée>", "alt": "…"}` :

```json
{
  "id": "1b4e28ba-2fa1-4d3b-9c5a-1f2e3d4c5b6a",
  "type": "hero",
  "eyebrow": null,
  "title": "J'installe l'ingénierie assistée par agents dans les équipes produit.",
  "lead": "Avec une qualité outillée, pas promise : chaque pull request passe des contrôles bloquants avant la prod.",
  "primaryCta": { "label": "Parlons de votre équipe", "href": "mailto:jean.marius@dyosis.com" },
  "secondaryCta": { "label": "Voir la preuve", "href": "#4e7b5bed-5cd4-4a6e-8f8d-4c5b6a7f8e9d" },
  "portrait": null,
  "bio": "**Jean Marius** · architecte et techlead. [À propos](/a-propos)"
}
```

`rich_text`, un texte libre en Markdown (20 000 caractères) :

```json
{
  "id": "2c5f39cb-3ab2-4e4c-8d6b-2a3f4e5d6c7b",
  "type": "rich_text",
  "title": "Ce que couvre l'audit",
  "body": "Quelques jours sur votre dépôt et votre CI :\n\n- ce qui entre en prod sans contrôle ;\n- les garde-fous à poser en premier."
}
```

`steps`, des étapes en cartes (6 au plus). Numérotées, le numéro « 01 » est ajouté par le site ; sinon `label` sert de sur-titre :

```json
{
  "id": "3d6a4adc-4bc3-4f5d-9e7c-3b4a5f6e7d8c",
  "type": "steps",
  "title": "Comment on travaille",
  "numbered": true,
  "items": [
    { "label": null, "title": "Audit court", "text": "Ce qui entre en prod sans contrôle, et les garde-fous à poser en premier." },
    { "label": null, "title": "Mise en place", "text": "Les contrôles bloquants et le découpage en specs pour vos agents." }
  ]
}
```

`case_study_highlight`, une étude de cas mise en avant. Sans titre ni introduction, le site reprend ceux de l'étude ; ses chiffres viennent de l'étude. Tant que l'étude n'est pas publiée, le bloc n'est pas affiché :

```json
{
  "id": "4e7b5bed-5cd4-4a6e-8f8d-4c5b6a7f8e9d",
  "type": "case_study_highlight",
  "eyebrow": "La preuve",
  "caseStudyId": "<id-de-l-etude-de-cas>",
  "title": null,
  "intro": null,
  "quote": "Depuis juillet 2026, aucune fusion dans main n'a pu contourner les contrôles.",
  "checklist": {
    "title": "Ce qui bloque chaque pull request",
    "items": ["Analyse statique au niveau maximal", "Suite de tests complète"],
    "footnote": null
  },
  "links": [{ "label": "Le code de ce site", "href": "https://github.com/MasterKafey/jean-marius.fr" }]
}
```

`checklist`, une liste de points (8 au plus) :

```json
{
  "id": "5f8c6cfe-6de5-4b7f-9a9e-5d6c7b8a9f0e",
  "type": "checklist",
  "title": "Ce que vous obtenez",
  "items": ["Un état de votre chaîne de livraison", "Les trois garde-fous à poser en premier"],
  "footnote": "Livrable écrit."
}
```

`references`, des missions passées (4 au plus), chacune pouvant renvoyer à une étude de cas (`caseStudyId`) :

```json
{
  "id": "6a9d7d0f-7ef6-4c8a-8b0f-6e7d8c9b0a1f",
  "type": "references",
  "title": "Références",
  "items": [
    { "period": "Depuis 2026", "title": "Plateforme média", "text": "Tech lead et architecte, 6 millions de visites par mois.", "caseStudyId": null }
  ],
  "footnote": "Et depuis 2018, plus de 150 développeurs formés."
}
```

`reviews`, les avis que Jean a affichés (`max` de 1 à 6) :

```json
{
  "id": "7b0e8e1a-8fa7-4d9b-9c1a-7f8e9d0c1b2a",
  "type": "reviews",
  "title": "Ce qu'en disent ceux qui ont travaillé avec moi",
  "max": 4
}
```

`faq`, des questions fréquentes (20 au plus, réponses en Markdown) :

```json
{
  "id": "8c1f9f2b-9ab8-4e0c-8d2b-8a9f0e1d2c3b",
  "type": "faq",
  "title": "Questions fréquentes",
  "items": [{ "question": "Travaillez-vous en remote ?", "answer": "Oui, ou en hybride depuis Clermont-Ferrand." }]
}
```

`cta`, le bandeau d'appel à l'action, avec la disponibilité de Jean si `showAvailability` :

```json
{
  "id": "9d2a0a3c-0bc9-4f1d-9e3c-9b0a1f2e3d4c",
  "type": "cta",
  "title": "Commencez par un audit court",
  "text": null,
  "button": { "label": "Demander un audit", "href": "mailto:jean.marius@dyosis.com" },
  "secondary": null,
  "showAvailability": true
}
```

**Retirer un type de bloc du code** demande de migrer d'abord les pages stockées (révisions en attente comprises) : un type inconnu, refusé à l'écriture en 422, fait échouer la lecture d'une page qui le contient déjà (500).

### Images du Markdown

Les champs Markdown (bio de l'accroche, texte libre, introduction d'une étude mise en avant, réponses de FAQ, texte de l'appel à l'action, corps d'une étude de cas, comme celui d'un article) n'acceptent que les **images du site** : l'envoyer d'abord (`POST /api/admin/media`), puis la citer par le chemin renvoyé, `![Description](/media/<fichier>)`. Toute autre image est refusée en 422 : « Seules les images du site sont acceptées : envoyez l'image dans l'admin. ».

### Études de cas

Elles suivent les règles des articles : l'agent crée des brouillons et les envoie en relecture, ne publie que si le réglage l'y autorise, et toute modification d'une étude déjà en ligne devient une révision que Jean valide. Routes : `GET` / `POST /api/admin/case-studies`, `GET` / `PUT /api/admin/case-studies/{id}`, puis `submit-for-review`, `back-to-draft` et `publish` comme pour les articles. Chaque chiffre est un nombre, daté (`asOf`, jamais dans le futur) et, de préférence, sourcé par une adresse `https://` :

```json
{ "value": 86.8, "unit": "%", "approximate": false, "label": "de couverture", "asOf": "2026-12-11", "sourceUrl": "https://github.com/ArchiLAN-dev" }
```

### Avis

Seulement des **sources vérifiables** : Malt, Codeur ou LinkedIn, avec le lien vers l'avis d'origine (`sourceUrl`, obligatoire, en `https://`, sur un domaine de la plateforme choisie). Les liens courts `lnkd.in` sont refusés (« Le lien doit mener à l'avis sur LinkedIn. ») : donner l'adresse complète de la recommandation LinkedIn.

L'agent **prépare** les avis (`POST /api/admin/reviews`, `PUT /api/admin/reviews/{id}`) et peut **retirer** un avis du site (`POST /api/admin/reviews/{id}/unselect`) ; **seul Jean les affiche** (`POST /api/admin/reviews/{id}/select`, 403 pour l'agent). L'affichage et le retrait sont immédiats, sans révision, et portent la version lue (`{"version": 2}`, 409 si l'avis a changé depuis). Sur un avis affiché, l'agent ne peut changer aucun champ (403) : il le retire du site, le modifie, et Jean seul le réaffiche.

```json
{
  "text": "Plus rien n'entre en production sans avoir été vérifié.",
  "author": "Prénom Nom",
  "authorRole": "CTO",
  "source": "linkedin",
  "sourceUrl": "https://www.linkedin.com/in/<profil>/details/recommendations/",
  "rating": null,
  "receivedOn": "2026-11-20"
}
```

## Qualité : lancer les gates en local

```bash
docker compose run --rm api composer qa   # back, base de test comprise
cd web && pnpm qa                          # front
```

## Licence

Tous droits réservés. Le code est public pour être consulté et évalué, pas pour être réutilisé : voir [LICENSE](LICENSE).
