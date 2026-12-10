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

Si le port 5432 est déjà pris sur votre machine : `DB_PORT=5433 docker compose up`.

### Dépendances PHP

Les dépendances sont installées à la construction de l'image et conservées dans le volume nommé `api_vendor`. Après une modification de `composer.lock`, les rafraîchir avec :

```bash
docker compose run --rm api composer install
# ou, depuis zéro
docker compose build api && docker compose down && docker volume rm <projet>_api_vendor
```

### Production

L'image `prod` (`docker build --target prod api`) n'embarque pas `api/.env`. `APP_SECRET` et `DATABASE_URL` **doivent** être injectés en variables d'environnement réelles ; s'ils manquent, l'application refuse de démarrer au lieu d'utiliser des valeurs de développement.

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
pnpm lhci
cd ..
docker compose -f compose.yaml -f compose.e2e.yaml down -v
```

Si le port 3000 est occupé : `WEB_PORT=3100` au démarrage de la stack, puis `E2E_BASE_URL=http://localhost:3100 pnpm e2e` et, pour Lighthouse, une option `--collect.url=` par page de `lighthouserc.json`, avec le port changé :

```bash
pnpm lhci --collect.url=http://localhost:3100/ \
  --collect.url=http://localhost:3100/articles \
  --collect.url=http://localhost:3100/articles/article-de-demonstration
```

La base e2e est jetable (tmpfs) et l'API tourne en `APP_ENV=test` ; ne jamais y lancer `composer qa`, qui partage ses données de test avec elle.

Au démarrage, l'API e2e crée ses comptes jetables (`app:e2e:seed`) puis le contenu de démonstration du blog (`app:e2e:seed-blog` : une catégorie et un article publié dont le slug a changé), que Lighthouse audite aussi. Les deux commandes refusent de tourner hors `APP_ENV=test`. Les scénarios Playwright préparent chacun leurs propres articles par l'API (port 8080, ou `E2E_API_URL`), avec des slugs uniques, et les suppriment à la fin (réussite ou échec) : ils ne dépendent ni de leur ordre ni d'une exécution précédente, et une stack réutilisée ne garde pas leurs articles.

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
- téléverser des images de couverture (JPEG, PNG ou WebP, 5 Mo et 40 mégapixels maximum). Chaque image est réencodée à l'envoi : ses métadonnées (EXIF, coordonnées GPS, XMP, commentaires) sont supprimées et ne sont jamais publiées ; l'orientation d'une photo de téléphone est appliquée avant ;
- mettre à jour la disponibilité affichée sur l'accueil.

### Ce que seul le propriétaire peut faire

Dépublier ou supprimer un article, valider ou rejeter une révision, changer les réglages, renommer ou supprimer une catégorie. L'API refuse ces actions au compte agent (403, « Action réservée au compte de Jean. ») et l'administration ne les lui propose pas.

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

Les catégories (renommage, suppression) et les réglages ne portent pas de version : la dernière écriture l'emporte. Ces actions sont réservées au propriétaire, en pratique seul à écrire.

### Dans le navigateur

L'administration n'ouvre **aucune boîte de dialogue** (`alert`, `confirm`, `prompt`) : un agent qui pilote Chrome y resterait bloqué. Les confirmations sont dans la page (« Supprimer », puis « Confirmer la suppression ») et chaque résultat s'affiche dans une zone `role="status"` (succès) ou `role="alert"` (erreur). Les boutons d'envoi restent désactivés tant que la page n'est pas prête.

## Qualité : lancer les gates en local

```bash
docker compose run --rm api composer qa   # back, base de test comprise
cd web && pnpm qa                          # front
```

## Licence

Tous droits réservés. Le code est public pour être consulté et évalué, pas pour être réutilisé : voir [LICENSE](LICENSE).
