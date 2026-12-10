# Plan 1 — Socle et disponibilité : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** poser le monorepo (API Symfony DDD, front Next.js, Docker, CI GitHub Actions avec toutes les quality gates) et livrer de bout en bout la fonctionnalité **disponibilité** : modifiable dans `/admin` par Jean ou par l'agent, affichée sur le site public.

**Architecture :** monorepo avec `api/` (Symfony 7.4, API REST JSON, modules DDD `Availability`, `Identity`, `AuditLog`, `Shared`, chacun découpé en `Domain` / `Application` / `Infrastructure`) et `web/` (Next.js App Router). Le front n'appelle l'API que côté serveur (Server Components et Server Actions). L'authentification se fait par jetons opaques émis par l'API : une session de 12 h pour le login humain ou agent dans l'admin, et des jetons personnels révocables pour l'agent qui passe par l'API. Le contrat d'API est un fichier OpenAPI généré par le back, dont le front tire son client typé.

**Tech Stack :** PHP 8.4, Symfony 7.4 LTS, Doctrine ORM 3, PostgreSQL 17, symfony/messenger, symfony/clock, nelmio/api-doc-bundle ; PHPStan (max + strict-rules), Deptrac, Rector, PHP-CS-Fixer, PHPUnit + paratest, Infection ; Node 24, pnpm, Next.js 16, React 19, TypeScript strict, openapi-typescript + openapi-fetch, Vitest + Testing Library, Playwright, Lighthouse CI ; Docker Compose ; GitHub Actions (dépôt public) ; commitlint, gitleaks, Trivy.

**Spec :** `docs/superpowers/specs/2026-12-10-refonte-jean-marius-fr-design.md`

## Feuille de route (plans suivants, chacun écrit au démarrage du précédent terminé)

1. **Socle + disponibilité** (ce plan).
2. **Contenus et révisions :** articles et catégories, médias, workflow brouillon → relecture → publié, révisions en attente avec diff et validation, publication programmée, réglage « l'agent peut publier », blog public.
3. **Pages en blocs, études de cas, avis :** précédé d'une étape de **maquettes à faire valider par Jean** (identité visuelle) ; pages Accueil, Offre, Réalisations, À propos avec les textes du dossier de prospection.
4. **Contact et journal :** formulaire, anti-spam, notification e-mail, messages dans l'admin, écran du journal d'audit.
5. **Référencement et migration WordPress :** métadonnées, images de partage, JSON-LD, sitemap, robots, import des 9 articles, redirections 301, seuils Lighthouse définitifs.
6. **Mise en production :** VPS, Traefik, déploiement CI, contrôle de santé et rollback, releases et changelog, Search Console, bascule DNS.

## Global Constraints

- Versions : PHP `>=8.4`, Symfony `7.4.*`, PostgreSQL `17`, Node `24`, pnpm `10`, Next.js `16`, React `19`.
- Dépendances du domaine : le code sous `api/src/*/Domain/` n'importe **rien** de `Symfony\`, `Doctrine\` ni d'aucun `Infrastructure` (vérifié par Deptrac).
- Langue : interface et textes en **français**. Code, noms de classes et de routes en **anglais**.
- Fuseau horaire métier : `Europe/Paris` pour toute notion de « date du jour ».
- Toute modification de donnée enregistre son **auteur** (`Actor` : id de compte + rôle `owner` | `agent`) dans le journal d'audit.
- Deux rôles seulement : `ROLE_OWNER` (Jean, tous les droits) et `ROLE_AGENT`. La hiérarchie est `ROLE_OWNER ⊃ ROLE_AGENT`.
- La disponibilité est une **action immédiate** : l'agent peut la modifier sans relecture (spec §6.4).
- Libellés publics exacts : `Disponible`, `Disponible à partir du {d MMMM yyyy}` (ex. « Disponible à partir du 5 janvier 2027 »), `En mission`.
- Message de disponibilité optionnel : **140 caractères maximum**.
- Gates bloquantes, seuils de départ (ils ne peuvent que monter) : couverture de lignes ≥ **90 %** sur `*/Domain` et `*/Application` ; MSI Infection ≥ **85 %** sur `*/Domain` ; Lighthouse performance ≥ **0.90**, accessibilité ≥ **0.95**, bonnes pratiques ≥ **0.95**, SEO ≥ **0.95**.
- Commits : Conventional Commits (`feat:`, `fix:`, `chore:`, `test:`, `docs:`, `ci:`), terminés par la ligne `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Aucun tarif n'apparaît sur le site (spec §3).
- **Mobile first et responsive** (public et admin) : styles de base pour 360 px, puis media queries `min-width` uniquement (`40rem`, `64rem`) ; aucun défilement horizontal de 360 px à 1440 px ; zones tactiles ≥ 44 × 44 px ; `<meta name="viewport" content="width=device-width, initial-scale=1">`. Les e2e tournent sur deux projets Playwright : `mobile` (Pixel 7) et `desktop` (Desktop Chrome, 1280 × 800). Lighthouse en preset mobile (le preset par défaut).

## Review Focus

1. **Date « à partir du » atteinte** : le jour J (heure de Paris), le site doit afficher `Disponible` sans que personne ne touche à rien, y compris juste après minuit. *Test : Task 3 (`effectiveStatus` à J-1 23:59 et J 00:00 Paris), Task 9 (revalidation à 60 s).*
2. **Jeton expiré ou révoqué** : un appel admin avec un jeton expiré ou révoqué renvoie 401, et l'admin Next.js renvoie vers `/admin/login` au lieu de planter. *Test : Task 5 (401 expiré/révoqué), Task 10 (redirection sur 401).*
3. **Force brute sur le login** : 5 échecs par minute et par couple IP + e-mail, puis 429. *Test : Task 5.*
4. **API indisponible côté front** : si l'API ne répond pas, les pages publiques s'affichent quand même, sans badge, au lieu de renvoyer une erreur 500. *Test : Task 9.*
5. **Saisie invalide dans l'admin** (date passée, date manquante pour « à partir du », message de plus de 140 caractères) : message d'erreur en français à côté du champ, et rien d'enregistré. *Test : Task 6 (422 + violations), Task 10 (affichage).*

---

### Task 1 : Monorepo, stack Docker et squelette de l'API

**Files :**
- Create : `compose.yaml`, `.env.example`, `README.md`, `.editorconfig`, `.gitignore`, `.gitattributes` (`* text=auto eol=lf`)
- Create : `api/` (squelette `symfony/skeleton:7.4.*`), `api/Dockerfile` (image `dunglas/frankenphp:1-php8.4`, extensions `pdo_pgsql intl opcache`, cible `dev` et cible `prod`)
- Create : `api/src/Shared/Infrastructure/Http/HealthController.php`
- Test : `api/tests/Api/HealthTest.php`

**Interfaces :**
- Produces : `GET /api/health` → `200 {"status":"ok"}` ; services compose `db` (postgres:17, port 5432), `api` (port 8080), `web` (port 3000, ajouté en Task 8). Variables : `DATABASE_URL`, `APP_SECRET`, `API_INTERNAL_URL=http://api:8080`.
- Arborescence imposée de `api/src/` : `<Module>/{Domain,Application,Infrastructure}/` ; tests sous `api/tests/{Unit,Integration,Api}/<Module>/`.

- [ ] **Step 1 : créer le squelette Symfony dans `api/`** (`composer create-project symfony/skeleton:"7.4.*" api`), puis ajouter `symfony/orm-pack`, `symfony/clock`, `symfony/messenger`, `symfony/uid`, `symfony/validator`, `symfony/serializer-pack`, `symfony/security-bundle`, `symfony/rate-limiter`, et en dev `symfony/test-pack`, `dama/doctrine-test-bundle`. Supprimer `src/Controller/` et `src/Entity/` générés. Mapping Doctrine en **XML** par module (`api/config/packages/doctrine.yaml` → `mappings` pour chaque `src/<Module>/Infrastructure/Doctrine/mapping`).
- [ ] **Step 2 : écrire le test qui échoue** `HealthTest::test_health_returns_ok` : `GET /api/health` → statut 200, JSON `{"status":"ok"}`.
- [ ] **Step 3 : lancer** `docker compose run --rm api bin/phpunit tests/Api/HealthTest.php`. Attendu : FAIL (404).
- [ ] **Step 4 : implémenter `HealthController::__invoke(): JsonResponse`**, route `GET /api/health`.
- [ ] **Step 5 : relancer le test.** Attendu : PASS. Vérifier aussi `docker compose up -d db api && curl -s localhost:8080/api/health`.
- [ ] **Step 6 : README** : prérequis (Docker), démarrage (`docker compose up`), commandes de qualité (complétées dans les tâches suivantes).
- [ ] **Step 7 : commit** `chore: monorepo, stack docker et squelette api`.

### Task 2 : Quality gates du back

**Files :**
- Create : `api/phpstan.dist.neon`, `api/deptrac.yaml`, `api/rector.php`, `api/.php-cs-fixer.dist.php`, `api/infection.json5`, `api/phpunit.dist.xml` (modifié)
- Modify : `api/composer.json` (scripts)
- Test : aucun fichier ; la vérification se fait par les commandes des Steps 3 et 4.

**Interfaces :**
- Produces : scripts composer appelés par la CI (Task 12) et par les développeurs :
  `composer qa:phpstan`, `qa:deptrac`, `qa:rector`, `qa:cs`, `qa:tests` (paratest), `qa:coverage` (seuil 90 %), `qa:infection` (MSI 85 %), `qa:audit`, `qa:doctrine` (`doctrine:schema:validate`), et `composer qa` qui enchaîne le tout.

- [ ] **Step 1 : installer** `phpstan/phpstan`, `phpstan/phpstan-strict-rules`, `phpstan/phpstan-symfony`, `phpstan/phpstan-doctrine`, `phpstan/phpstan-phpunit`, `deptrac/deptrac`, `rector/rector`, `friendsofphp/php-cs-fixer`, `brianium/paratest`, `infection/infection`.
- [ ] **Step 2 : configurer.** PHPStan `level: max` sur `src` et `tests`. Deptrac avec les couches `Domain` (regex `src/.*/Domain/`), `Application`, `Infrastructure`, `Vendor` (`Symfony\`, `Doctrine\`). Règles : `Domain → []` (aucune dépendance hors de lui-même et de `Shared/Domain`), `Application → Domain`, `Infrastructure → Application, Domain, Vendor`. Rector avec les sets PHP 8.4 + Symfony 7.4 + qualité du code. PHP-CS-Fixer `@Symfony` + `@PER-CS2.0` + `declare_strict_types`. Infection sur `src/*/Domain` avec `minMsi: 85`. Couverture : `phpunit.dist.xml` avec `<source>` sur `src/*/Domain` et `src/*/Application`, et seuil vérifié par `qa:coverage`. PHPUnit fige `date.timezone=UTC` ; le métier utilise `Europe/Paris` explicitement.
- [ ] **Step 3 : prouver que la gate Deptrac mord.** Créer temporairement `src/Shared/Domain/Bad.php` qui fait `use Symfony\Component\HttpFoundation\Request;`, lancer `composer qa:deptrac`. Attendu : échec mentionnant `Domain` → `Vendor`. Supprimer le fichier.
- [ ] **Step 4 : lancer `composer qa`.** Attendu : tout passe (Infection et la couverture tolèrent l'absence de code `Domain` à ce stade, avec `--ignore-msi-with-no-mutations`).
- [ ] **Step 5 : commit** `ci: quality gates du back (phpstan max, deptrac, rector, cs, infection)`.

### Task 3 : Domaine Disponibilité (TDD pur)

**Files :**
- Create : `api/src/Shared/Domain/Actor.php`, `api/src/Shared/Domain/ActorRole.php`, `api/src/Shared/Domain/DomainEvent.php`, `api/src/Shared/Domain/RecordsEvents.php` (trait)
- Create : `api/src/Availability/Domain/AvailabilityStatus.php`, `Availability.php`, `AvailabilityChanged.php`, `InvalidAvailability.php`, `AvailabilityRepository.php`
- Test : `api/tests/Unit/Availability/Domain/AvailabilityTest.php`

**Interfaces :**
- Produces :
  - `enum ActorRole: string { case Owner = 'owner'; case Agent = 'agent'; }`
  - `final readonly class Actor { __construct(public string $accountId, public ActorRole $role) }`
  - `interface DomainEvent { public function occurredAt(): \DateTimeImmutable; }`
  - `trait RecordsEvents { protected function record(DomainEvent $e): void; /** @return list<DomainEvent> */ public function pullEvents(): array; }`
  - `enum AvailabilityStatus: string { case Available = 'available'; case AvailableFrom = 'available_from'; case OnMission = 'on_mission'; }`
  - `final class Availability` (singleton, `public const string ID = 'site'`) :
    - `static function initial(\DateTimeImmutable $now): self` → `Available`, sans date ni message
    - `function change(AvailabilityStatus $status, ?\DateTimeImmutable $availableFrom, ?string $message, Actor $actor, \DateTimeImmutable $now): void` → enregistre `AvailabilityChanged`
    - `function effectiveStatus(\DateTimeImmutable $now): AvailabilityStatus`
    - accesseurs `status()`, `availableFrom(): ?\DateTimeImmutable` (date seule, à minuit Europe/Paris), `message(): ?string`, `updatedAt()`
  - `final readonly class AvailabilityChanged implements DomainEvent { __construct(public Actor $actor, public AvailabilityStatus $status, public ?\DateTimeImmutable $availableFrom, public ?string $message, private \DateTimeImmutable $occurredAt) }`
  - `final class InvalidAvailability extends \DomainException` avec `static missingDate()`, `static dateNotAllowed()`, `static dateNotInFuture()`, `static messageTooLong()` ; chaque exception expose `field(): string` (`availableFrom` | `message`).
  - `interface AvailabilityRepository { public function get(): Availability; public function save(Availability $a): void; }`

- [ ] **Step 1 : écrire les tests qui échouent** (`$paris = new \DateTimeZone('Europe/Paris')`) :
  - `test_initial_is_available` : `initial($now)->status() === Available`, `availableFrom() === null`.
  - `test_change_to_on_mission_records_event_with_actor` : après `change(OnMission, null, 'Jusqu\'à fin mars', $agent, $now)`, `pullEvents()` renvoie un `AvailabilityChanged` dont `actor->role === Agent`, puis `pullEvents()` renvoie `[]`.
  - `test_available_from_requires_date` : `change(AvailableFrom, null, …)` → `InvalidAvailability`, `field() === 'availableFrom'`.
  - `test_date_not_allowed_for_other_statuses` : `change(OnMission, new DateTimeImmutable('2027-01-05', $paris), …)` → `InvalidAvailability::dateNotAllowed`.
  - `test_date_must_be_strictly_in_future` : avec `$now = 2026-12-10 15:00 Paris`, la date `2026-12-10` → `dateNotInFuture` ; la date `2026-12-11` est acceptée.
  - `test_message_max_140_chars` : 140 caractères acceptés (multi-octets : `str_repeat('é', 140)`), 141 → `messageTooLong`. Un message vide ou composé d'espaces est normalisé à `null`.
  - `test_effective_status_switches_at_paris_midnight` : statut `AvailableFrom` au `2027-01-05`. `effectiveStatus(2027-01-04 23:59:59 Paris) === AvailableFrom` ; `effectiveStatus(2027-01-05 00:00:00 Paris) === Available` ; `effectiveStatus(2027-01-04 23:30:00 UTC)` (= 00:30 à Paris) `=== Available`.
- [ ] **Step 2 : lancer** `bin/phpunit tests/Unit/Availability`. Attendu : FAIL (classes absentes).
- [ ] **Step 3 : implémenter** les classes ci-dessus. Pour comparer les dates, convertir `$now` en `Europe/Paris` et le ramener à minuit.
- [ ] **Step 4 : relancer.** Attendu : PASS. Puis `composer qa:infection` : MSI ≥ 85 % (ajouter des tests jusqu'à l'atteindre, sans affaiblir le seuil).
- [ ] **Step 5 : commit** `feat(availability): domaine disponibilité`.

### Task 4 : Persistance et lecture publique `GET /api/availability`

**Files :**
- Create : `api/src/Availability/Infrastructure/Doctrine/mapping/Availability.orm.xml`, `api/src/Availability/Infrastructure/Doctrine/DoctrineAvailabilityRepository.php`
- Create : `api/src/Availability/Application/AvailabilityView.php`, `GetAvailability.php` (query handler)
- Create : `api/src/Availability/Infrastructure/Http/GetAvailabilityController.php`
- Create : `api/migrations/Version20261210000001.php` (table `availability` + ligne initiale `id='site', status='available'`)
- Test : `api/tests/Integration/Availability/DoctrineAvailabilityRepositoryTest.php`, `api/tests/Api/Availability/GetAvailabilityTest.php`

**Interfaces :**
- Consumes : `Availability`, `AvailabilityRepository` (Task 3).
- Produces :
  - `final readonly class AvailabilityView { public string $status; public string $effectiveStatus; public ?string $availableFrom /* 'Y-m-d' */; public ?string $message; public string $updatedAt /* ATOM */; static function from(Availability $a, \DateTimeImmutable $now): self }`
  - `final readonly class GetAvailability { __invoke(): AvailabilityView }` (utilise `Psr\Clock\ClockInterface`)
  - `GET /api/availability` → `200` avec `AvailabilityView` en JSON, en-tête `Cache-Control: public, max-age=60`.

- [ ] **Step 1 : tests d'intégration qui échouent** : `test_get_returns_seeded_site_row` (après migrations, `get()->status() === Available`) ; `test_save_then_get_roundtrip` (OnMission + message relus à l'identique).
- [ ] **Step 2 : test API qui échoue** `test_get_availability_returns_view` : 200, clés exactes `status`, `effectiveStatus`, `availableFrom`, `message`, `updatedAt` ; avec une `MockClock` et une disponibilité `available_from` passée, `effectiveStatus === 'available'`.
- [ ] **Step 3 : lancer.** Attendu : FAIL.
- [ ] **Step 4 : implémenter** le mapping XML (champs `status` en string, `available_from` en `date_immutable` nullable, `message` en `varchar(140)` nullable, `updated_at`), le dépôt, la migration, la vue, le handler et le contrôleur. `get()` lève une `\LogicException` si la ligne manque, car c'est une erreur de déploiement.
- [ ] **Step 5 : relancer.** Attendu : PASS ; `composer qa` vert.
- [ ] **Step 6 : commit** `feat(availability): persistance et lecture publique`.

### Task 5 : Identité — comptes, login, jetons, limitation de débit

**Files :**
- Create : `api/src/Identity/Domain/Account.php`, `AccountRepository.php`, `ApiToken.php`, `ApiTokenKind.php`, `ApiTokenRepository.php`
- Create : `api/src/Identity/Application/Login.php`, `IssuePersonalToken.php`, `RevokeToken.php`, `IssuedToken.php`
- Create : `api/src/Identity/Infrastructure/Doctrine/…` (mappings + dépôts), `api/src/Identity/Infrastructure/Security/SecurityUser.php`, `TokenHandler.php`, `CurrentActor.php`
- Create : `api/src/Identity/Infrastructure/Http/LoginController.php`, `LogoutController.php`, `MeController.php`
- Create : `api/src/Identity/Infrastructure/Console/CreateAccountCommand.php`, `IssueTokenCommand.php`, `RevokeTokenCommand.php`
- Modify : `api/config/packages/security.yaml`, `api/config/packages/rate_limiter.yaml`
- Create : migration `accounts` + `api_tokens`
- Test : `api/tests/Unit/Identity/Domain/ApiTokenTest.php`, `api/tests/Api/Identity/LoginTest.php`, `api/tests/Api/Identity/TokenAccessTest.php`

**Interfaces :**
- Consumes : `Actor`, `ActorRole` (Task 3).
- Produces :
  - `enum ApiTokenKind: string { case Session = 'session'; case Personal = 'personal'; }`
  - `ApiToken::issue(string $accountId, ApiTokenKind $kind, string $name, \DateTimeImmutable $now): array{0: ApiToken, 1: string /* jeton en clair, 32 octets aléatoires en base64url préfixés "jm_" */}` ; seul le **SHA-256** est stocké. `Session` expire à `now + 12h`, `Personal` n'expire pas. `isUsable(\DateTimeImmutable $now): bool` (ni révoqué ni expiré) ; `revoke(\DateTimeImmutable $now): void`.
  - `Account` : `id` (UUID v7), `email` (unique, en minuscules), `passwordHash`, `role: ActorRole`.
  - `POST /api/auth/login` `{email, password}` → `200 {"token": "jm_…", "expiresAt": ATOM, "role": "owner"|"agent"}` ; `401 {"error":"invalid_credentials"}` ; `429` après 5 échecs par minute pour un même couple IP + e-mail.
  - `POST /api/auth/logout` (authentifié) → `204`, révoque le jeton courant.
  - `GET /api/admin/me` → `200 {"id","email","role"}`.
  - Firewall `api_admin` sur `^/api/(admin|auth/logout)` avec `access_token` (en-tête `Authorization: Bearer`) et `TokenHandler`. `role_hierarchy: { ROLE_OWNER: [ROLE_AGENT] }`. `access_control: ^/api/admin → ROLE_AGENT`.
  - `CurrentActor::get(): Actor` (service d'infrastructure, lit l'utilisateur de sécurité courant).
  - Commandes : `app:account:create <email> <owner|agent>` (mot de passe demandé de façon interactive, ou lu dans `--password-stdin`) ; `app:token:issue <email> <name>` (affiche le jeton **une seule fois**) ; `app:token:revoke <tokenId>`.

- [ ] **Step 1 : tests unitaires qui échouent** (`ApiTokenTest`) : le hash stocké ≠ le jeton en clair et vaut `hash('sha256', $plain)` ; session inutilisable à `now + 12h + 1s` ; personnel utilisable à `now + 10 ans` ; révoqué inutilisable.
- [ ] **Step 2 : tests API qui échouent** :
  - `LoginTest::test_login_success_returns_token_and_role` ; `test_wrong_password_401` ; `test_sixth_failed_attempt_in_a_minute_is_429` (5 × 401 puis 429).
  - `TokenAccessTest::test_me_without_token_401` ; `test_me_with_session_token_200` ; `test_expired_session_token_401` (`MockClock` avancée de 12 h 1 s) ; `test_revoked_personal_token_401` ; `test_logout_revokes_token` (après `204`, `me` → 401).
- [ ] **Step 3 : lancer.** Attendu : FAIL.
- [ ] **Step 4 : implémenter** domaine, application, mappings, migration, sécurité, contrôleurs et commandes. Mots de passe hachés avec l'algorithme `auto`. Le login compare en temps constant via le hasher, et répond 401 sans distinguer « compte inconnu » de « mauvais mot de passe ».
- [ ] **Step 5 : relancer.** Attendu : PASS ; `composer qa` vert.
- [ ] **Step 6 : commit** `feat(identity): comptes, login par jeton, jetons personnels`.

### Task 6 : Modifier la disponibilité + journal d'audit

**Files :**
- Create : `api/src/Availability/Application/ChangeAvailability.php` (commande), `ChangeAvailabilityHandler.php`
- Create : `api/src/Shared/Application/EventPublisher.php` (port), `api/src/Shared/Infrastructure/Messenger/MessengerEventPublisher.php`
- Create : `api/src/AuditLog/Domain/AuditEntry.php`, `AuditLogRepository.php` ; `api/src/AuditLog/Application/RecordAvailabilityChange.php` (listener) ; `api/src/AuditLog/Infrastructure/Doctrine/…` ; migration `audit_entries`
- Create : `api/src/Availability/Infrastructure/Http/ChangeAvailabilityController.php`
- Test : `api/tests/Unit/Availability/Application/ChangeAvailabilityHandlerTest.php`, `api/tests/Api/Availability/ChangeAvailabilityTest.php`

**Interfaces :**
- Consumes : `Availability::change`, `AvailabilityRepository` (Task 3/4), `CurrentActor::get()` (Task 5), `AvailabilityView` (Task 4).
- Produces :
  - `final readonly class ChangeAvailability { __construct(public AvailabilityStatus $status, public ?string $availableFrom /* 'Y-m-d' */, public ?string $message, public Actor $actor) }`
  - `ChangeAvailabilityHandler::__invoke(ChangeAvailability $c): AvailabilityView` : charge, modifie, sauvegarde, publie `pullEvents()`.
  - `interface EventPublisher { public function publish(DomainEvent ...$events): void; }`
  - `AuditEntry` : `id`, `occurredAt`, `actorAccountId`, `actorRole`, `action` (`'availability.changed'`), `subjectType` (`'availability'`), `subjectId` (`'site'`), `payload` (json : status, availableFrom, message).
  - `PUT /api/admin/availability` `{status, availableFrom?, message?}` → `200 AvailabilityView` ; `422 {"violations":[{"field":"availableFrom"|"message"|"status","message":"<texte FR>"}]}` ; `401` sans jeton.
  - Messages d'erreur exacts : `missingDate` → « Indiquez la date de disponibilité. » ; `dateNotAllowed` → « La date ne s'applique qu'au statut « Disponible à partir du ». » ; `dateNotInFuture` → « La date doit être postérieure à aujourd'hui. » ; `messageTooLong` → « 140 caractères maximum. » ; statut inconnu → « Statut inconnu. »

- [ ] **Step 1 : test unitaire du handler qui échoue** (dépôt et publisher en mémoire) : `test_change_saves_and_publishes_event_with_actor`.
- [ ] **Step 2 : tests API qui échouent** :
  - `test_owner_changes_to_on_mission` → 200, puis `GET /api/availability` reflète le changement, et une ligne `audit_entries` existe avec `actor_role='owner'`, `action='availability.changed'`.
  - `test_agent_can_change_immediately` (jeton personnel d'agent) → 200, audit avec `actor_role='agent'`.
  - `test_past_date_422` → `violations[0].field === 'availableFrom'`, message exact ci-dessus, et la base n'a pas changé.
  - `test_message_141_chars_422`.
  - `test_without_token_401`.
- [ ] **Step 3 : lancer.** Attendu : FAIL.
- [ ] **Step 4 : implémenter.** Le contrôleur désérialise, valide le format (`status` dans l'enum, date au format `Y-m-d`), construit la commande avec `CurrentActor::get()`, et traduit `InvalidAvailability` en 422 avec le message exact. Le bus d'événements messenger est synchrone (`sync://`).
- [ ] **Step 5 : relancer.** Attendu : PASS ; `composer qa` vert.
- [ ] **Step 6 : commit** `feat(availability): modification par owner/agent avec journal d'audit`.

### Task 7 : Contrat OpenAPI

**Files :**
- Create : `api/config/packages/nelmio_api_doc.yaml`, attributs OpenAPI sur les contrôleurs des Tasks 1, 4, 5 et 6
- Create : `api/openapi.json` (généré, commité)
- Modify : `api/composer.json` (scripts `openapi:dump`, `qa:openapi`)
- Test : `api/tests/Api/OpenApiTest.php`

**Interfaces :**
- Produces : `api/openapi.json` (OpenAPI 3.1), source unique du client front (Task 8). `composer qa:openapi` régénère dans un fichier temporaire et échoue s'il diffère du fichier commité.

- [ ] **Step 1 : test qui échoue** `test_spec_documents_all_routes` : le JSON généré contient les chemins `/api/health`, `/api/availability`, `/api/admin/availability`, `/api/auth/login`, `/api/auth/logout`, `/api/admin/me`, le schéma `AvailabilityView` et le schéma de sécurité `bearer`.
- [ ] **Step 2 : lancer.** Attendu : FAIL.
- [ ] **Step 3 : installer `nelmio/api-doc-bundle`, annoter, ajouter les scripts, générer `api/openapi.json`.**
- [ ] **Step 4 : relancer** le test et `composer qa:openapi`. Attendu : PASS. Modifier un attribut sans régénérer → `qa:openapi` échoue ; annuler.
- [ ] **Step 5 : commit** `feat(api): contrat openapi versionné`.

### Task 8 : Squelette Next.js et quality gates du front

**Files :**
- Create : `web/` (`create-next-app` : TypeScript, App Router, `src/`, ESLint, sans Tailwind imposé — CSS Modules par défaut, l'identité visuelle arrive au plan 3), `web/Dockerfile`, service `web` dans `compose.yaml`
- Create : `web/src/lib/api/schema.d.ts` (généré), `web/src/lib/api/client.ts`
- Create : `web/vitest.config.ts`, `web/playwright.config.ts`, `web/lighthouserc.json`, `web/.prettierrc`
- Modify : `web/package.json` (scripts), `web/tsconfig.json` (`strict`, `noUncheckedIndexedAccess`)
- Test : `web/src/lib/api/client.test.ts`

**Interfaces :**
- Consumes : `api/openapi.json` (Task 7).
- Produces :
  - `pnpm api:generate` (`openapi-typescript ../api/openapi.json -o src/lib/api/schema.d.ts`) ; `pnpm qa:api` échoue si le fichier généré diffère du fichier commité.
  - `client.ts` : `export const publicApi = createClient<paths>({ baseUrl: process.env.API_INTERNAL_URL })` ; `export function adminApi(token: string)` (même client avec `Authorization: Bearer`). Module marqué `import 'server-only'`.
  - Scripts : `lint` (`eslint --max-warnings 0`), `typecheck` (`tsc --noEmit`), `format:check`, `test` (vitest), `e2e` (playwright), `lhci`, `qa` (enchaîne lint, typecheck, format:check, test, qa:api).

- [ ] **Step 1 : générer l'application et installer** `openapi-typescript`, `openapi-fetch`, `server-only`, `vitest`, `@testing-library/react`, `@testing-library/jest-dom`, `jsdom`, `@playwright/test`, `@lhci/cli`, `prettier`.
- [ ] **Step 2 : test qui échoue** `client.test.ts` › `adminApi sends bearer header` : avec un `fetch` simulé, `adminApi('jm_x').GET('/api/admin/me')` envoie `Authorization: Bearer jm_x` vers `${API_INTERNAL_URL}/api/admin/me`.
- [ ] **Step 3 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 4 : implémenter `client.ts`** et générer `schema.d.ts`.
- [ ] **Step 5 : lancer** `pnpm qa`. Attendu : PASS. `docker compose up` sert `localhost:3000`.
- [ ] **Step 6 : commit** `chore(web): squelette next.js, client api typé, gates front`.

### Task 9 : Badge de disponibilité public

**Files :**
- Create : `web/src/features/availability/getAvailability.ts`, `formatAvailability.ts`, `AvailabilityBadge.tsx`, `AvailabilityBadge.module.css`
- Modify : `web/src/app/layout.tsx` (en-tête avec badge), `web/src/app/page.tsx` (accueil provisoire : nom, accroche du dossier, badge, lien de contact `mailto:jean.marius@dyosis.com` en attendant le plan 4)
- Test : `web/src/features/availability/formatAvailability.test.ts`, `AvailabilityBadge.test.tsx`, `getAvailability.test.ts`

**Interfaces :**
- Consumes : `publicApi` (Task 8), `GET /api/availability` (Task 4).
- Produces :
  - `getAvailability(): Promise<AvailabilityView | null>` : `fetch` avec `next: { revalidate: 60, tags: ['availability'] }`. Renvoie `null` sur une erreur réseau ou une réponse non 2xx (après un `console.error`).
  - `formatAvailability(v: AvailabilityView): string` : utilise **`effectiveStatus`** et les libellés exacts des Global Constraints (date formatée `Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Paris' })`).
  - `<AvailabilityBadge />` (Server Component async) : rien si `null` ; sinon le libellé, puis le message s'il existe. Attribut `data-status={effectiveStatus}` pour le style et les tests.
  - Accroche provisoire (texte exact du dossier) : « J'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise. »

- [ ] **Step 1 : tests qui échouent** :
  - `formatAvailability` : `{effectiveStatus:'available'}` → `Disponible` ; `{effectiveStatus:'available_from', availableFrom:'2027-01-05'}` → `Disponible à partir du 5 janvier 2027` ; `{effectiveStatus:'on_mission'}` → `En mission`.
  - `AvailabilityBadge` affiche aussi le message quand il est présent, et ne rend rien quand `getAvailability` renvoie `null`.
  - `getAvailability` renvoie `null` quand `fetch` rejette, et quand l'API répond 500.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS. Avec `docker compose up`, la page d'accueil affiche « Disponible ». Après `docker compose stop api`, la page s'affiche toujours, sans badge.
- [ ] **Step 5 : commit** `feat(web): badge de disponibilité public`.

### Task 10 : Admin — connexion et écran Disponibilité

**Files :**
- Create : `web/src/features/auth/session.ts`, `web/src/features/auth/actions.ts` (Server Actions `login`, `logout`)
- Create : `web/src/app/admin/login/page.tsx`, `web/src/app/admin/(protected)/layout.tsx`, `web/src/app/admin/(protected)/page.tsx` (redirige vers `disponibilite`), `web/src/app/admin/(protected)/disponibilite/page.tsx`, `web/src/features/availability/AvailabilityForm.tsx`, `web/src/features/availability/actions.ts`
- Create : `web/src/middleware.ts`
- Test : `web/src/features/availability/AvailabilityForm.test.tsx`, `web/src/features/auth/session.test.ts`

**Interfaces :**
- Consumes : `adminApi(token)` (Task 8), `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/admin/me` (Task 5), `PUT /api/admin/availability` (Task 6), `getAvailability` (Task 9).
- Produces :
  - Cookie `jm_session` : `httpOnly`, `secure` (hors dev), `sameSite: 'lax'`, `path: '/admin'`, expiration = `expiresAt` du jeton.
  - `getSession(): Promise<{ token: string; role: 'owner' | 'agent'; email: string } | null>` (appelle `/api/admin/me` ; un 401 supprime le cookie et renvoie `null`).
  - `middleware.ts` : `/admin/*` sauf `/admin/login` → redirection vers `/admin/login?next=<chemin>` si le cookie est absent. La vérification réelle se fait dans `(protected)/layout.tsx` via `getSession()`, qui redirige aussi vers le login en cas de 401.
  - `saveAvailability(prev: FormState, data: FormData): Promise<FormState>` avec `type FormState = { ok: boolean; errors: Partial<Record<'status'|'availableFrom'|'message', string>> }`. En cas de succès : `revalidateTag('availability')`.
  - Formulaire accessible et pilotable par un agent : `<fieldset>` de 3 boutons radio avec les libellés **exacts** `Disponible`, `Disponible à partir du`, `En mission` ; champ date `<label>Date de disponibilité</label>` affiché seulement pour « à partir du » ; `<label>Message (optionnel)</label>` avec un compteur `n/140` ; bouton `Enregistrer` ; message de succès `Disponibilité enregistrée.` dans une `role="status"` ; erreurs reliées par `aria-describedby`.
  - En-tête de l'admin : e-mail et rôle connectés (`Jean` / `Agent`), bouton `Se déconnecter`.
  - Page de login : champs `<label>E-mail</label>` et `<label>Mot de passe</label>`, bouton `Se connecter`. Sur un 401, le texte exact « Identifiants invalides. » ; sur un 429, « Trop de tentatives, réessayez dans une minute. ». Après connexion, redirection vers `next` s'il commence par `/admin/`, sinon vers `/admin`.

- [ ] **Step 1 : tests qui échouent** :
  - `AvailabilityForm` : le champ date n'apparaît que quand « Disponible à partir du » est coché ; une erreur `availableFrom` renvoyée par l'action s'affiche sous le champ (texte exact de la Task 6) ; le compteur affiche `141/140` en état d'erreur.
  - `session.test.ts` : `getSession` renvoie `null` et supprime le cookie quand `/api/admin/me` répond 401.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter** les pages, actions, middleware et formulaire (`useActionState`).
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS. Vérification manuelle : créer un compte owner (`docker compose exec api bin/console app:account:create jean@… owner`), se connecter, passer en « En mission », constater que la page d'accueil change (au plus 60 s, immédiatement grâce à `revalidateTag`).
- [ ] **Step 5 : commit** `feat(admin): connexion et gestion de la disponibilité`.

### Task 11 : Tests de bout en bout et Lighthouse

**Files :**
- Create : `compose.e2e.yaml` (surcharge : base jetable, `APP_ENV=test`, build de production du front)
- Create : `api/src/Identity/Infrastructure/Console/SeedE2eCommand.php` (`app:e2e:seed`, active seulement en `APP_ENV=test` : crée `owner@e2e.test` et `agent@e2e.test`, mot de passe `e2e-password`)
- Create : `web/e2e/availability.spec.ts`, `web/e2e/auth.spec.ts`, `web/e2e/layout.spec.ts`
- Modify : `web/lighthouserc.json`

**Interfaces :**
- Consumes : tout ce qui précède.
- Produces : `pnpm e2e` contre `docker compose -f compose.yaml -f compose.e2e.yaml up` ; `pnpm lhci` avec les seuils des Global Constraints sur `/`.

- [ ] **Step 1 : écrire les specs Playwright** :
  - `auth.spec.ts` › `redirects to login when not authenticated` (`/admin/disponibilite` → `/admin/login?next=…`) ; `wrong password shows error` (texte « Identifiants invalides. ») ; `logout returns to login`.
  - Les deux projets `mobile` et `desktop` exécutent toutes les specs. `layout.spec.ts` › `no horizontal scroll` : sur `/`, `/admin/login` et `/admin/disponibilite`, `document.documentElement.scrollWidth <= window.innerWidth`.
  - `availability.spec.ts` › `owner sets on mission and public site shows it` (sélection par libellés accessibles : `getByLabel('En mission')`, `getByRole('button', {name: 'Enregistrer'})`, puis `/` contient `En mission`) ; `agent can change availability` ; `past date shows validation error`.
- [ ] **Step 2 : lancer** la stack e2e puis `pnpm e2e`. Corriger jusqu'au PASS (les specs décrivent un comportement déjà livré : un échec signale un vrai défaut, pas un test à affaiblir).
- [ ] **Step 3 : configurer `lighthouserc.json`** (assertions : `categories:performance ≥ 0.9`, `accessibility ≥ 0.95`, `best-practices ≥ 0.95`, `seo ≥ 0.95`) et lancer `pnpm lhci`. Attendu : PASS (ajouter `<title>`, `<meta name="description">`, `lang="fr"` si besoin).
- [ ] **Step 4 : commit** `test: e2e playwright et seuils lighthouse`.

### Task 12 : Pipeline GitHub Actions avec toutes les gates

**Files :**
- Create : `.github/workflows/ci.yml`, `commitlint.config.mjs`, `.gitleaks.toml`, `.github/dependabot.yml` (composer, npm, github-actions, docker ; hebdomadaire)
- Modify : `README.md` (sections « Quality gates » et « Piloter le site avec un agent »)

**Interfaces :**
- Consumes : scripts `composer qa:*` (Tasks 2, 7), `pnpm qa`, `pnpm e2e`, `pnpm lhci` (Tasks 8, 11).
- Produces : workflow `CI` déclenché sur `pull_request` et `push` vers `main`, `permissions: contents: read` par défaut. Chaque job est une gate ; les noms de jobs ci-dessous sont **exactement** ceux à déclarer comme *required status checks* dans la protection de branche de `main` :
  - `api-static` : phpstan, deptrac, rector (dry-run), cs, doctrine-validate
  - `api-tests` : paratest + couverture ≥ 90 % (service `postgres:17`), rapport JUnit publié en artefact
  - `api-infection` : MSI ≥ 85 %
  - `web-static` : lint, typecheck, format:check
  - `web-tests` : vitest
  - `contract` : `composer qa:openapi` puis `pnpm qa:api`
  - `commitlint` : commits de la PR (`--from base.sha --to head.sha`)
  - `security` : `composer audit`, `pnpm audit --audit-level high`, gitleaks (`gitleaks/gitleaks-action`, historique complet `fetch-depth: 0`)
  - `images` : build des images `api` et `web` en cible `prod`, scan Trivy (`aquasecurity/trivy-action`, `severity: HIGH,CRITICAL`, `ignore-unfixed: true`, `exit-code: 1`)
  - `e2e` : stack `compose.e2e.yaml` sur le runner `ubuntu-latest` (Docker natif), Playwright puis Lighthouse CI ; rapport Playwright et traces en artefacts en cas d'échec
  - Le job `deploy` arrive au plan 6.
  - Versions : `shivammathur/setup-php` (PHP 8.4, extensions `pdo_pgsql, intl`, coverage `pcov`), `actions/setup-node` (Node 24) + `pnpm/action-setup` (pnpm 10). Caches : dossier cache de composer (clé `composer.lock`), store pnpm (clé `pnpm-lock.yaml`). Les actions tierces sont **épinglées par SHA de commit**, avec la version en commentaire.
  - Dépôt public : le workflow n'utilise aucun secret à ce stade ; les PR venant de forks tournent sans secrets.

- [ ] **Step 1 : écrire `.github/workflows/ci.yml`**, `commitlint.config.mjs` (`@commitlint/config-conventional`), `.gitleaks.toml` (règles par défaut + allowlist des fixtures e2e) et `.github/dependabot.yml`. README : liste des gates avec la commande locale équivalente de chacune ; section « Piloter le site avec un agent » : créer le compte agent (`app:account:create <email> agent`), émettre et révoquer un jeton personnel (`app:token:issue` / `app:token:revoke`), et utiliser un **profil Chrome dédié** connecté avec le compte agent, jamais celui de Jean.
- [ ] **Step 2 : valider le workflow localement** avec `actionlint` (via `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest`). Attendu : aucune erreur.
- [ ] **Step 3 : commit** `ci: workflow github actions avec quality gates bloquantes`.
- [ ] **Step 4 : publication — ne PAS faire sans accord explicite de Jean.** Créer le dépôt GitHub public, pousser, et activer la protection de `main` avec les checks requis listés ci-dessus. C'est une publication : le contrôleur demande à Jean le nom du dépôt et son feu vert avant toute commande `gh repo create` ou `git push`. Ensuite, prouver que deux gates mordent sur une PR jetable (un `use Doctrine\…` dans un fichier `Domain` fait échouer `api-static` ; un commit `wip` fait échouer `commitlint`), puis fermer la PR et supprimer la branche.

---

## Couverture de la spec par ce plan

| Spec | Couvert ici | Plan |
|---|---|---|
| §5 Architecture (API REST DDD/TDD, Next.js, PostgreSQL, Docker) | Tasks 1–8 | 1 |
| §6.2 Disponibilité | Tasks 3, 4, 6, 9, 10 | 1 |
| §6.3 Admin (socle : login, écran Disponibilité) | Task 10 | 1 (le reste : 2–4) |
| §6.4 Comptes Jean/agent, jetons, actions immédiates, journal, profil Chrome dédié | Tasks 5, 6, 10, 12 (le profil Chrome dédié est une procédure, documentée dans le README) | 1 |
| §8 / §8.1 Quality gates (hors deploy et release) | Tasks 2, 7, 8, 11, 12 | 1 (deploy : 6) |
| §6.1, §6.3 contenus, §6.5, §6.6, §7 | — | 2 à 6 |
