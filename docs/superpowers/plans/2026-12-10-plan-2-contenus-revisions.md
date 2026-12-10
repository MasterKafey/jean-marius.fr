# Plan 2 — Contenus et révisions : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** l'agent (ou Jean) rédige des articles depuis l'admin ou l'API ; ils passent par brouillon → relecture → publication (éventuellement programmée) ; toute modification par l'agent d'un article déjà publié devient une **révision en attente** que Jean valide ou rejette après avoir vu les différences ; le blog public affiche les articles publiés.

**Architecture :** un module DDD `Blog` (agrégats `Article` et `Category`, objet valeur `ArticleContent`, révision en attente portée par l'agrégat), un module `Settings` (réglage « l'agent peut publier directement »), un module `Media` (image de couverture sur disque local). Le journal d'audit devient générique : tout événement de domaine qui implémente `AuditableEvent` est enregistré dans la même transaction. Le front ajoute le blog public (`/articles`) et les écrans d'admin (articles, révisions, catégories, réglages). Le mécanisme de révision est écrit pour être réutilisé tel quel par les études de cas et les pages fixes (plan 3).

**Tech Stack :** celle du plan 1, plus `react-markdown` + `remark-gfm` + `rehype-highlight` (rendu Markdown sans HTML brut) et `diff` (jsdiff, affichage des différences) côté front.

**Spec :** `docs/superpowers/specs/2026-12-10-refonte-jean-marius-fr-design.md` (§6.1 Articles, §6.3, §6.4, §8). Reports du plan 1 : `docs/superpowers/plans/2026-12-10-plan-1-bilan-et-reports.md`.

## Décisions du builder (à relire par Jean)

- **Une seule catégorie par article** (les articles WordPress n'en ont qu'une : Missions, Snippets, Évènement).
- **Réglage « l'agent peut publier directement »** : il autorise l'agent à publier un article qui n'est pas encore en ligne. Il ne lui permet **jamais** de modifier directement un article en ligne : ses modifications restent des révisions que seul Jean valide (décision de Jean, §6.4).
- **Seul Jean** dépublie, supprime, valide ou rejette une révision, gère le réglage et supprime une catégorie.
- **Relecture et publication exigent un article complet** : titre, slug, description, contenu, catégorie, et texte alternatif si une couverture est choisie.
- **Programmation** : un article « publié » avec une date future est « Programmé » ; il apparaît seul à cette date (le front lit l'API sans cache, `connection()` est déjà en place).
- **Changement de slug d'un article en ligne** : l'ancien slug reste résolu et le front redirige en 308 vers le nouveau ; les 301 WordPress restent au plan 5.
- **Modifications simultanées** (Jean et l'agent) : verrou optimiste par numéro de version ; une version périmée renvoie 409 et rien n'est écrasé.
- **Images** : JPEG, PNG ou WebP, 5 Mo maximum, vérification du contenu réel (pas seulement l'extension), SVG refusé ; fichier nommé par son empreinte ; servi par l'API et relayé par une route Next `/media/...`.
- **Diff** : champ par champ ; le contenu Markdown est comparé ligne à ligne.

## Global Constraints

Toutes celles du plan 1 s'appliquent (versions, Deptrac, français/anglais, `Europe/Paris`, `Actor` dans le journal, deux rôles, mobile first, seuils, Conventional Commits, aucun tarif). En plus :

- Statuts d'article et libellés exacts : `draft` « Brouillon », `in_review` « En relecture », `published` « Publié » (ou « Programmé » si `publishedAt` est dans le futur), `unpublished` « Dépublié ».
- Champs et limites : titre ≤ **120**, titre de référencement optionnel ≤ **70**, description ≤ **160**, slug `^[a-z0-9]+(?:-[a-z0-9]+)*$` ≤ **100**, contenu Markdown ≤ **100 000** caractères, texte alternatif ≤ **200**.
- Messages d'erreur exacts (422) : « Le titre est obligatoire. », « {n} caractères maximum. », « Le slug ne peut contenir que des minuscules, des chiffres et des tirets. », « Ce slug est déjà utilisé. », « La description est obligatoire pour publier. », « Le contenu est obligatoire pour publier. », « Choisissez une catégorie. », « Décrivez l'image de couverture. », « Date invalide. », « Format accepté : JPEG, PNG ou WebP. », « 5 Mo maximum. », « Le nom est obligatoire. », « Cette catégorie contient des articles. ».
- Codes d'erreur JSON de l'API : `invalid_request` (400), `unauthorized` (401), `forbidden` (403), `not_found` (404), `method_not_allowed` (405), `conflict` (409), `too_many_attempts` (429) ; les 422 gardent `{"violations":[...]}`.
- Textes de l'admin exacts : boutons « Enregistrer », « Envoyer en relecture », « Renvoyer en brouillon », « Publier », « Dépublier », « Supprimer », « Valider la révision », « Rejeter la révision » ; case « Proposer comme révision » (Jean seulement) ; champ « Date de publication » ; messages « Article enregistré. », « Modification enregistrée comme révision : Jean doit la valider. », « Révision validée. », « Révision rejetée. », « Le contenu a été modifié entre-temps. Rechargez la page. », « Action réservée au compte de Jean. ».
- Rendu Markdown public : **aucun HTML brut** interprété ; liens `javascript:` et `data:` neutralisés ; liens externes en `rel="noopener noreferrer"`.
- Blog public : 10 articles par page, du plus récent au plus ancien (`publishedAt`).

## Review Focus

1. **Article programmé** : avant `publishedAt` (heure de Paris), il n'apparaît ni dans la liste, ni par son slug, ni dans le décompte de sa catégorie ; à l'heure dite il apparaît sans action de personne. *Test : Task 7 (MockClock, une minute avant et à l'heure exacte).*
2. **L'agent modifie un article en ligne** (titre, slug, couverture ou contenu) : la version publique ne change pas d'un caractère tant que Jean n'a pas validé, y compris quand le réglage « l'agent peut publier » est activé. *Test : Task 4 (domaine), Task 6 (API), Task 12 (e2e).*
3. **Jean et l'agent enregistrent en même temps** : le second enregistrement avec une version périmée reçoit 409 et l'admin affiche « Le contenu a été modifié entre-temps. Rechargez la page. » sans rien écraser. *Test : Task 5 (repository), Task 6 (API), Task 10 (front).*
4. **Markdown hostile** (`<script>`, `<img onerror>`, lien `javascript:`) écrit par l'agent : affiché comme du texte ou neutralisé, jamais exécuté, sur la page publique comme dans l'aperçu de l'admin. *Test : Task 9.*
5. **Fichier piégé à l'envoi** : un SVG renommé `.png`, un PDF ou une image de 6 Mo sont refusés avec un message en français, et rien n'est écrit sur le disque. *Test : Task 8.*

---

### Task 1 : Socle partagé — journal générique, erreurs JSON, contextes Deptrac

**Files :**
- Create : `api/src/Shared/Domain/AuditableEvent.php`, `api/src/AuditLog/Application/RecordAuditEntry.php`, `api/src/Shared/Infrastructure/Http/JsonErrorListener.php`
- Delete : `api/src/AuditLog/Application/RecordAvailabilityChange.php`
- Modify : `api/src/Availability/Domain/AvailabilityChanged.php`, `api/config/services.yaml`, `api/deptrac.yaml`, `api/src/Shared/Infrastructure/Http/Schema/ErrorSchema.php`, `api/src/Shared/Infrastructure/Http/Schema/ViolationSchema.php`, migration (FK `api_tokens.account_id → accounts.id`)
- Test : `api/tests/Unit/AuditLog/RecordAuditEntryTest.php`, `api/tests/Api/Shared/JsonErrorsTest.php`, `api/tests/Integration/Identity/ApiTokenForeignKeyTest.php`

**Interfaces :**
- Produces :
  - `interface AuditableEvent extends DomainEvent { public function actor(): Actor; public function auditAction(): string; public function auditSubjectType(): string; public function auditSubjectId(): string; /** @return array<string, mixed> */ public function auditPayload(): array; }`
  - `RecordAuditEntry::__invoke(AuditableEvent $event): void`, branché sur `event.bus` pour toute classe qui implémente `AuditableEvent`.
  - Réponses JSON sous `/api/*` : 404 `{"error":"not_found"}`, 405 `{"error":"method_not_allowed"}`, 403 `{"error":"forbidden"}`.
  - `ErrorSchema.error` : enum avec les 7 codes des Global Constraints. `ViolationSchema.field` devient `string`. Chaque endpoint documente ses champs possibles dans la description de sa réponse 422.

- [ ] **Step 1 : tests qui échouent.**
  - `testRecordsAnyAuditableEvent` : un faux `AuditableEvent` produit une `AuditEntry` avec la même action, le même sujet, la même charge et le même acteur.
  - `testAvailabilityChangeIsStillAudited` : le test de changement de disponibilité du plan 1 reste vert sans modification.
  - `JsonErrorsTest` :
    - `testUnknownApiRouteReturnsJson404` (`GET /api/nope` → 404, `{"error":"not_found"}`) ;
    - `testWrongMethodReturnsJson405` (`DELETE /api/health` → 405) ;
    - `testNonApiRouteIsUntouched`.
  - `testTokenCannotReferenceMissingAccount` : insérer un jeton avec un `account_id` inconnu lève une violation de clé étrangère.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
  - `AvailabilityChanged` implémente `AuditableEvent`, avec l'action `availability.changed` et la même charge qu'aujourd'hui.
  - Le journal n'importe plus rien du module `Availability`.
  - Deptrac :
    - les modules (`Availability`, `Identity`, `AuditLog`, `Blog`, `Settings`, `Media`) ne dépendent que d'eux-mêmes et de `Shared` ;
    - une exception unique : l'`Infrastructure` d'un module peut implémenter le port `Application` d'un autre module.
  - Détection des violations d'unicité par SQLSTATE `23505` au lieu du texte du message (report du plan 1).
  - Régénérer `openapi.json` et `web/src/lib/api/schema.d.ts`.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `refactor(api): journal d'audit générique, erreurs json et contextes deptrac`.

### Task 2 : Module Settings — « l'agent peut publier directement »

**Files :**
- Create : `api/src/Settings/{Domain/SiteSettings.php, Domain/SiteSettingsChanged.php, Domain/SiteSettingsRepository.php, Application/ChangeSettings.php, Application/GetSettings.php, Application/SettingsView.php, Infrastructure/Doctrine/*, Infrastructure/Http/{GetSettingsController.php, ChangeSettingsController.php, Schema/*}}`, migration
- Test : `api/tests/Unit/Settings/SiteSettingsTest.php`, `api/tests/Api/Settings/SettingsTest.php`

**Interfaces :**
- Produces :
  - `SiteSettings::agentCanPublish(): bool` (défaut `false`, singleton `site`).
  - `SiteSettings::change(bool $agentCanPublish, Actor $actor, \DateTimeImmutable $at): void`, qui lève `Forbidden` si `$actor->role !== ActorRole::Owner`.
  - `App\Shared\Domain\Forbidden` (exception, traduite en 403 `forbidden`).
  - `GET /api/admin/settings` → `{agentCanPublish: bool}` (owner et agent).
  - `PUT /api/admin/settings` `{agentCanPublish: bool}` → 200, 403 pour l'agent.
  - Port pour le module Blog : `App\Blog\Application\AgentPublishingPolicy { public function agentCanPublish(): bool; }`, implémenté par `App\Settings\Infrastructure\SettingsAgentPublishingPolicy`.
  - Événement audité : action `settings.changed`.

- [ ] **Step 1 : tests qui échouent.**
  - `testDefaultsToAgentCannotPublish`.
  - `testOwnerCanEnableAgentPublishing`, avec un événement qui porte l'acteur.
  - `testAgentCannotChangeSettings`, qui lève `Forbidden`.
  - API : `testAgentGets403WhenChangingSettings`, `testOwnerChangeIsAudited`, `testAgentCanReadSettings`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Suivre la forme du module `Availability` : handler, `wrapInTransaction` dans le contrôleur, attributs OpenAPI.
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(settings): réglage « l'agent peut publier directement »`.

### Task 3 : Domaine Blog — catégories, contenu et cycle de vie d'un article

**Files :**
- Create : `api/src/Blog/Domain/{Category.php, CategoryRepository.php, Article.php, ArticleContent.php, ArticleStatus.php, Slug.php, ArticleRepository.php, InvalidArticle.php, ArticleNotFound.php, ArticleEvent.php (et un événement par action)}`
- Test : `api/tests/Unit/Blog/{SlugTest.php, ArticleContentTest.php, ArticleLifecycleTest.php, CategoryTest.php}`

**Interfaces :**
- Produces :
  - `Slug::fromString(string): Slug` (valide le motif et la limite de 100) et `Slug::fromTitle(string): Slug` (minuscules, accents retirés, `œ→oe`, `æ→ae`, tout autre caractère devient `-`, tirets fusionnés et retirés aux bords, coupé à 100).
  - `ArticleContent` (readonly) : `title`, `seoTitle: ?string`, `slug: Slug`, `description`, `body`, `categoryId: ?string`, `coverMediaId: ?string`, `coverAlt: ?string`. Méthodes `withChanges(array $fields): self`, `violations(bool $forPublication): list<array{field:string,message:string}>` et `equals(self): bool`.
  - `ArticleStatus` : `Draft`, `InReview`, `Published`, `Unpublished`.
  - `Article::create(string $id, ArticleContent $content, Actor $actor, \DateTimeImmutable $at): self`, avec le statut `Draft` et la version 1.
  - `Article::submitForReview(Actor, at)`, `backToDraft(Actor, at)`, `publish(Actor, bool $agentCanPublish, ?\DateTimeImmutable $publishedAt, \DateTimeImmutable $at)`, `unpublish(Actor, at)`, `assertDeletable(Actor)`.
  - Accesseurs : `status()`, `version()`, `content()` (version en ligne ou de travail), `publishedAt()`, `isVisibleAt(\DateTimeImmutable): bool`, `formerSlugs(): list<string>`.
  - `Category::create(string $id, string $name, Slug $slug)` et `rename(string $name)`.
  - Exceptions : `InvalidArticle` (porte la liste des violations), `Forbidden`.
  - Événements `AuditableEvent` : `article.created`, `article.submitted_for_review`, `article.sent_back_to_draft`, `article.published`, `article.unpublished`, `article.deleted`, `category.created`, `category.renamed`, `category.deleted`.

- [ ] **Step 1 : tests qui échouent.**
  - `SlugTest` :
    - `Slug::fromTitle("L'IA écrit, l'architecte décide !")` donne `l-ia-ecrit-l-architecte-decide` ;
    - un titre de 150 caractères donne un slug de 100 caractères au plus, sans tiret final ;
    - `fromString("Bad_Slug")` lève une violation avec le message exact des Global Constraints.
  - `ArticleContentTest` :
    - un brouillon sans description est valide ;
    - pour publier sans description, la violation est `description` « La description est obligatoire pour publier. » ;
    - une couverture sans texte alternatif donne « Décrivez l'image de couverture. » ;
    - un titre de 121 caractères donne « 120 caractères maximum. ».
  - `ArticleLifecycleTest` :
    - `testAgentCannotPublishWhenSettingIsOff` lève `Forbidden` ;
    - `testAgentCanPublishWhenSettingIsOn` ;
    - `testOwnerPublishesWithFutureDateIsScheduled` : `isVisibleAt` est faux une minute avant, vrai à l'heure exacte ;
    - `testPublishIncompleteArticleFails`, avec les violations ;
    - `testOnlyOwnerUnpublishes` ;
    - `testDeletePublishedArticleIsRefused` (il faut dépublier d'abord) ;
    - `testAgentCannotDelete` ;
    - `testEveryTransitionRecordsAnAuditableEventWithActor` ;
    - `testIllegalTransitionsAreRefused` : publier un article déjà publié, ou renvoyer en brouillon un article publié.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Le domaine pur porte toutes les règles de permission et de transition, et l'horloge est passée en paramètre.
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS, MSI ≥ 85 % sur `Blog/Domain`.
- [ ] **Step 5 : commit** `feat(blog): domaine des articles et des catégories`.

### Task 4 : Domaine Blog — modification, révision en attente et verrou de version

**Files :**
- Modify : `api/src/Blog/Domain/Article.php`
- Create : `api/src/Blog/Domain/{PendingRevision.php, EditOutcome.php, StaleVersion.php}`
- Test : `api/tests/Unit/Blog/ArticleRevisionTest.php`

**Interfaces :**
- Produces :
  - `Article::edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome`, avec `EditOutcome` : `Applied` | `RevisionSaved`.
  - Règles :
    - Une version différente de la version courante lève `StaleVersion`.
    - Un article qui n'est pas en ligne (`Draft`, `InReview`, `Unpublished`) est modifié directement.
    - Sur un article `Published` :
      - par l'agent, ou par Jean avec `asRevision`, la modification crée ou remplace l'unique `PendingRevision` (contenu complet, auteur, date) ;
      - par Jean sans `asRevision`, elle s'applique directement.
    - Une modification qui ne change rien ne crée pas de révision.
    - Chaque modification réussie incrémente la version.
  - `Article::approveRevision(Actor, at)` et `rejectRevision(Actor, at)` : Jean seulement. Valider remplace le contenu en ligne. Si le slug change, l'ancien slug passe dans `formerSlugs`.
  - `pendingRevision(): ?PendingRevision`.
  - Événements : `article.edited` (charge : la liste des champs modifiés), `article.revision_saved`, `article.revision_approved`, `article.revision_rejected`.

- [ ] **Step 1 : tests qui échouent.**
  - `testAgentEditOfPublishedArticleLeavesLiveContentUntouched` : titre, slug, couverture et contenu modifiés. Vérifie que `content()` est strictement égal à l'avant et que `pendingRevision()->content` porte les changements.
  - `testAgentEditStaysARevisionEvenWhenAgentCanPublish`.
  - `testSecondAgentEditReplacesThePendingRevision`.
  - `testOwnerEditOfPublishedArticleAppliesDirectly`.
  - `testOwnerCanChooseRevision`.
  - `testStaleVersionIsRefused` : lève `StaleVersion`, rien ne change.
  - `testApproveSwapsContentAndKeepsFormerSlug`.
  - `testRejectDropsRevision`.
  - `testAgentCannotApproveOrReject` : lève `Forbidden`.
  - `testUnpublishKeepsPendingRevision`.
  - `testNoOpEditCreatesNothing`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(blog): révisions en attente et verrou de version`.

### Task 5 : Persistance Blog

**Files :**
- Create : `api/src/Blog/Infrastructure/Doctrine/{DoctrineArticleRepository.php, DoctrineCategoryRepository.php, mapping/*.orm.xml}`, migration
- Test : `api/tests/Integration/Blog/{ArticleRepositoryTest.php, CategoryRepositoryTest.php}`

**Interfaces :**
- Produces :
  - `ArticleRepository` : `get(string $id): Article` (lève `ArticleNotFound`), `save(Article): void`, `remove(Article): void`, `slugTaken(Slug $slug, ?string $exceptArticleId): bool` (sur les slugs en ligne, les slugs de révision en attente et les anciens slugs), `findVisible(\DateTimeImmutable $now, ?string $categoryId, int $page, int $pageSize): array{items: list<Article>, total: int}`, `findVisibleBySlug(string $slug, \DateTimeImmutable $now): ?Article` (accepte aussi un ancien slug), `findForAdmin(?ArticleStatus $status): list<Article>`.
  - `CategoryRepository` : `get`, `all`, `save`, `remove`, `countVisibleArticles(string $categoryId, \DateTimeImmutable $now): int`, `hasArticles(string $categoryId): bool`.
  - La colonne `version` utilise le verrou optimiste Doctrine (`<field … version="true">`) : un `save` concurrent lève `StaleVersion`.
  - Contenu et révision en colonnes typées. Pas de JSON pour les champs interrogés : `slug`, `status`, `published_at`, `category_id`.
  - Index unique sur `articles.slug`, table `article_former_slugs` (slug unique) et FK vers `categories`.

- [ ] **Step 1 : tests qui échouent.**
  - `testRoundTripKeepsLiveContentAndPendingRevision`.
  - `testConcurrentSaveWithOldVersionThrowsStaleVersion` : deux EntityManager chargent le même article et enregistrent tour à tour.
  - `testFindVisibleExcludesScheduledDraftAndUnpublished`.
  - `testFindVisibleOrdersByPublishedAtDescAndPaginates` : 12 articles donnent 10 + 2.
  - `testFindVisibleBySlugResolvesFormerSlug`.
  - `testSlugTakenIncludesFormerAndPendingSlugs`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** `composer qa:doctrine` doit rester vert.
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(blog): persistance des articles, révisions et catégories`.

### Task 6 : API d'administration Blog

**Files :**
- Create : `api/src/Blog/Application/*` (une commande et un handler par action, `ArticleAdminView`, `CategoryView`) et `api/src/Blog/Infrastructure/Http/Admin/*` (contrôleurs et schémas OpenAPI)
- Test : `api/tests/Api/Blog/{AdminArticlesTest.php, AdminRevisionsTest.php, AdminCategoriesTest.php}`, et mise à jour de `api/tests/Api/OpenApiConformanceTest.php`

**Interfaces :**
- Consumes : Tasks 2 à 5 ; `CurrentActor` ; `AgentPublishingPolicy`.
- Produces (toutes les routes sont sous `/api/admin`, owner et agent sauf mention) :
  - `GET /articles?status=` → `ArticleAdminSummary[]` : `{id, status, title, slug, publishedAt, updatedAt, hasPendingRevision}`.
  - `POST /articles` → 201 `ArticleAdminView`. Le corps est un `ArticleContentInput` ; `slug` est optionnel et déduit du titre.
  - `GET /articles/{id}` → `ArticleAdminView` : `{id, status, version, content: ArticleContentView, pendingRevision: {content, authorRole, createdAt} | null, publishedAt, createdAt, updatedAt}`.
  - `PUT /articles/{id}` `{version, changes: Partial<ArticleContentInput>, asRevision?: bool}` → 200 `{outcome: "applied" | "revision_saved", article: ArticleAdminView}`.
  - `POST /articles/{id}/submit-for-review`, `POST /articles/{id}/back-to-draft`.
  - `POST /articles/{id}/publish` `{publishedAt?: ISO 8601 avec décalage}`.
  - `POST /articles/{id}/unpublish` (owner).
  - `POST /articles/{id}/revision/approve` (owner), `POST /articles/{id}/revision/reject` (owner).
  - `DELETE /articles/{id}` (owner) → 204.
  - `GET /categories` → `CategoryView[]` : `{id, name, slug, articleCount}`. `POST /categories` `{name}`, `PUT /categories/{id}` `{name}`, `DELETE /categories/{id}` (owner ; 422 « Cette catégorie contient des articles. »).
  - Erreurs :
    - 400 `invalid_request` ;
    - 403 `forbidden` ;
    - 404 `not_found` ;
    - 409 `conflict` pour une version périmée ;
    - 422 violations, avec les champs `title`, `seoTitle`, `slug`, `description`, `body`, `categoryId`, `coverMediaId`, `coverAlt`, `publishedAt`, `name`.
  - Chaque action et l'événement d'audit qu'elle produit s'exécutent dans une seule transaction.

- [ ] **Step 1 : tests qui échouent** (noms en camelCase) :
  - `testAgentCreatesDraftAndSubmitsForReview` ;
  - `testAgentPublishGets403UntilOwnerEnablesSetting` ;
  - `testAgentEditOfPublishedArticleReturnsRevisionSavedAndLiveContentUnchanged` (relecture par `GET /api/admin/articles/{id}` : `content` inchangé, `pendingRevision` rempli ; la vérification côté public est en Task 7) ;
  - `testOwnerApprovesRevision` ;
  - `testAgentApproveGets403` ;
  - `testStaleVersionGets409Conflict` ;
  - `testDuplicateSlugGets422` avec « Ce slug est déjà utilisé. » ;
  - `testPublishIncompleteGets422WithFieldViolations` ;
  - `testAgentDeleteGets403` ;
  - `testEveryWriteIsAuditedWithActorRole` ;
  - `testDeleteUsedCategoryGets422`.
  - Ajouter les réponses de ces routes à `OpenApiConformanceTest`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Régénérer `openapi.json` et le client typé.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(blog): api d'administration des articles, révisions et catégories`.

### Task 7 : API publique Blog

**Files :**
- Create : `api/src/Blog/Application/{ListPublishedArticles.php, GetPublishedArticle.php, ListCategories.php, PublicArticleView.php, PublicArticleSummary.php}` et `api/src/Blog/Infrastructure/Http/Public/*`
- Test : `api/tests/Api/Blog/PublicArticlesTest.php`

**Interfaces :**
- Produces :
  - `GET /api/articles?page=1&category={slug}` → `{items: PublicArticleSummary[], page, pageSize: 10, total}`. Un résumé vaut `{slug, title, description, category: {slug, name}, cover: {url, alt} | null, publishedAt}`. Une page hors bornes renvoie `items: []`, et une catégorie inconnue renvoie 404.
  - `GET /api/articles/{slug}` → `PublicArticleView`, c'est-à-dire le résumé plus `seoTitle` et `body` (Markdown). Le champ `slug` est toujours le slug canonique, même si la requête utilise un ancien slug. Un article absent ou non visible renvoie 404.
  - `GET /api/categories` → `[{slug, name, articleCount}]`, où `articleCount` ne compte que les articles visibles.
  - `cover.url` vaut `/media/{fichier}`, un chemin relatif servi par le front.
  - L'API publique ne renvoie jamais de révision en attente.

- [ ] **Step 1 : tests qui échouent.**
  - `testScheduledArticleIsInvisibleOneMinuteBeforeAndVisibleAtPublishedAt` : MockClock à 09:59 et 10:00, heure de Paris, pour la liste, le slug et le décompte.
  - `testDraftInReviewAndUnpublishedAreInvisible`.
  - `testFormerSlugReturnsCanonicalSlug`.
  - `testPendingRevisionNeverLeaks` : un article en ligne avec une révision de l'agent (titre, slug, contenu modifiés) est servi exactement comme avant ; le nouveau slug de la révision renvoie 404.
  - `testPaginationAndCategoryFilter`.
  - `testUnknownCategoryGets404`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(blog): api publique des articles`.

### Task 8 : Images de couverture

**Files :**
- Create : `api/src/Media/{Domain/Media.php, Domain/MediaRepository.php, Domain/MediaStorage.php, Application/UploadMedia.php, Infrastructure/LocalMediaStorage.php, Infrastructure/Doctrine/*, Infrastructure/Http/{UploadMediaController.php, ServeMediaController.php}}`, migration ; `web/src/app/media/[file]/route.ts` ; volume `api_media` dans `compose.yaml`
- Test : `api/tests/Api/Media/MediaTest.php`, `web/src/app/media/[file]/route.test.ts`

**Interfaces :**
- Produces :
  - `POST /api/admin/media` (multipart, champ `file`) → 201 `{id, url: "/media/{sha256-32}.{ext}", width, height}`. Le type est déterminé depuis le contenu (`finfo`, puis `getimagesize`) : seuls `image/jpeg`, `image/png` et `image/webp` sont acceptés, avec une taille de 5 Mo au plus. Un même fichier envoyé deux fois renvoie le même média.
  - `GET /api/media/{file}` → l'image, avec `Cache-Control: public, max-age=31536000, immutable` et `X-Content-Type-Options: nosniff` ; 404 si le fichier est absent.
  - `MEDIA_DIR` vaut `%kernel.project_dir%/var/media` et est monté sur un volume.
  - La route Next `GET /media/[file]` relaie vers `API_INTERNAL_URL/api/media/[file]` en gardant les en-têtes de cache. Elle refuse tout nom qui ne respecte pas `^[a-f0-9]{32}\.(jpg|png|webp)$`.
  - L'événement `media.uploaded` est audité.

- [ ] **Step 1 : tests qui échouent.**
  - `testUploadsPngAndServesItImmutable`.
  - `testSvgRenamedPngIsRefused` : 422, « Format accepté : JPEG, PNG ou WebP. », et aucun fichier créé.
  - `testPdfIsRefused`.
  - `testSixMegabytesIsRefused` : « 5 Mo maximum. ».
  - `testSameFileTwiceReturnsSameMedia`.
  - `testAnonymousUploadGets401`.
  - Front : `rejects path traversal names`, `proxies cache headers`.
- [ ] **Step 2 : lancer** `composer qa:tests` et `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** L'écriture passe par un fichier temporaire suivi d'un `rename`. Après l'envoi, `coverMediaId` d'un article doit référencer un média existant (422 sinon) : ajouter cette vérification dans le handler d'édition de la Task 6.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(media): images de couverture`.

### Task 9 : Blog public (front)

**Files :**
- Create : `web/src/features/blog/{getArticles.ts, getArticle.ts, getCategories.ts, Markdown.tsx, ArticleCard.tsx, Pagination.tsx, formatDate.ts}`, `web/src/app/articles/page.tsx`, `web/src/app/articles/[slug]/page.tsx`, `web/src/app/articles/categorie/[slug]/page.tsx`, ainsi que leurs styles
- Test : `web/src/features/blog/*.test.ts(x)`

**Interfaces :**
- Consumes : Task 7.
- Produces :
  - Les lectures publiques suivent `getAvailability` : `no-store`, timeout de 2 s, `null` en cas d'échec.
  - Échecs : quand l'API ne répond pas, la liste affiche « Les articles sont momentanément indisponibles. » et la page d'un article renvoie 503. Un article absent renvoie `notFound()`.
  - `/articles/[slug]` déclenche `permanentRedirect('/articles/{canonique}')` quand le slug canonique diffère du slug demandé.
  - `generateMetadata` renvoie le titre (`seoTitle ?? title`) et la description.
  - `<Markdown source>` : composant serveur `react-markdown` + `remark-gfm` + `rehype-highlight`, sans `rehype-raw`. Il ne laisse passer que les URL `http:`, `https:`, `mailto:` ou relatives. Les liens externes portent `rel="noopener noreferrer"`. Les titres Markdown commencent à `h2`, car le titre de l'article est le seul `h1`.
  - `formatDate` produit « 18 avril 2026 » en Europe/Paris, avec « 1er » pour le premier du mois (même règle que la disponibilité).
  - Pagination : liens `?page=n` avec `aria-current="page"` et des cibles d'au moins 44 px.
  - Lien « Articles » dans l'en-tête public.

- [ ] **Step 1 : tests qui échouent.**
  - `Markdown` :
    - `renders <script> as text` ;
    - `drops javascript: and data: links` ;
    - `strips img onerror` ;
    - `adds noopener to external links` ;
    - `shifts headings so the page keeps a single h1`.
  - `article page redirects permanently from a former slug`.
  - `article page renders 404 for missing article`.
  - `list shows unavailable message when API is down`.
  - `pagination marks current page`.
  - `formatDate uses 1er`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** CSS mobile first, avec des blocs de code défilant horizontalement **dans leur boîte** et jamais la page.
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(web): blog public`.

### Task 10 : Admin — articles (liste, édition, cycle de vie)

**Files :**
- Create :
  - `web/src/features/auth/requireSession.ts`
  - `web/src/app/admin/(protected)/articles/{page.tsx, nouveau/page.tsx, [id]/page.tsx}`
  - `web/src/features/articles/{ArticleForm.tsx, ArticleActions.tsx, MarkdownField.tsx, CoverField.tsx, actions.ts, statusLabel.ts, parisDateTime.ts}`
  - la navigation de l'admin dans `web/src/app/admin/(protected)/layout.tsx`
- Modify : `web/src/lib/api/client.ts` (restreindre le Proxy aux verbes HTTP, report du plan 1)
- Test : `web/src/features/articles/*.test.ts(x)`, `web/src/features/auth/requireSession.test.ts`, `web/src/lib/api/client.test.ts`

**Interfaces :**
- Consumes : Tasks 6 et 8, `getSession`.
- Produces :
  - `requireSession(): Promise<Session>` : redirige vers `/admin/login?next=<chemin courant>` si la session est absente ou expirée. Chaque page et chaque Server Action de l'admin l'appellent eux-mêmes.
  - Navigation : « Disponibilité », « Articles », « Catégories », « Réglages ». Le lien « Réglages » n'est affiché qu'à Jean.
  - Liste des articles :
    - filtre par statut, avec les libellés exacts ;
    - badge « Révision en attente » ;
    - lien « Nouvel article ».
  - Formulaire :
    - champs « Titre », « Titre de référencement (optionnel) », « Slug », « Description », « Catégorie », « Image de couverture », « Texte alternatif », « Contenu (Markdown) » avec l'onglet « Aperçu », « Date de publication » ;
    - un champ caché `version` ;
    - la case « Proposer comme révision » pour Jean seulement ;
    - les compteurs `n/120`, `n/70` et `n/160` ;
    - même conception que `AvailabilityForm` : `method="post"`, bouton désactivé avant l'hydratation, `aria-invalid` et `aria-describedby`, message dans `role="status"` ou `role="alert"`.
  - Les actions de cycle de vie n'apparaissent que si le rôle et le statut les permettent. Une action refusée (403) affiche « Action réservée au compte de Jean. », un conflit (409) affiche le message exact des Global Constraints.
  - Après l'enregistrement par l'agent d'un article en ligne, la page affiche « Modification enregistrée comme révision : Jean doit la valider. ».
  - `parisDateTime` convertit un `datetime-local` à l'heure de Paris en ISO 8601 avec décalage, et inversement. Il doit être juste aux changements d'heure.
  - `publicApi` n'expose que `GET`, `POST`, `PUT`, `DELETE`, `PATCH`, `HEAD` et `OPTIONS` ; `await publicApi` ne bloque pas.

- [ ] **Step 1 : tests qui échouent.**
  - `requireSession redirects with next when session is missing`.
  - `agent does not see Publier when setting is off`.
  - `agent does not see Dépublier, Supprimer`.
  - `owner sees Proposer comme révision`.
  - `409 shows the reload message`.
  - `403 shows the owner-only message`.
  - `revision_saved outcome shows the revision message`.
  - `parisDateTime round-trips 2027-03-28T02:30 and 2027-10-31T02:30 correctly` : changements d'heure ; le premier horaire n'existe pas et doit être refusé avec « Date invalide. ».
  - `publicApi then is undefined`.
  - `submit button disabled before hydration`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(admin): rédaction et publication des articles`.

### Task 11 : Admin — révisions, catégories, réglages

**Files :**
- Create :
  - `web/src/features/articles/{RevisionDiff.tsx, diffContent.ts}`
  - `web/src/app/admin/(protected)/articles/[id]/revision/page.tsx`
  - `web/src/app/admin/(protected)/categories/page.tsx`
  - `web/src/features/categories/*`
  - `web/src/app/admin/(protected)/reglages/page.tsx`
  - `web/src/features/settings/*`
- Test : les fichiers `*.test.ts(x)` correspondants

**Interfaces :**
- Consumes : Tasks 2 et 6.
- Produces :
  - `diffContent(live: ArticleContentView, revision: ArticleContentView): list<{field, label, kind: "unchanged" | "changed", parts?: {value, added?, removed?}[]}>`. Le corps est comparé ligne par ligne (`diffLines`), les autres champs mot par mot (`diffWords`).
  - Rendu : les ajouts sont en `<ins>` et les retraits en `<del>`, avec un texte caché « ajouté » ou « retiré » pour les lecteurs d'écran. La comparaison ne repose pas uniquement sur la couleur.
  - La page de révision montre l'auteur et la date, les champs modifiés en premier, puis les champs inchangés repliés. Elle propose « Valider la révision » et « Rejeter la révision », réservés à Jean ; l'agent voit la page en lecture seule.
  - Catégories : liste, création et renommage ; suppression réservée à Jean.
  - Réglages, réservés à Jean : une case « L'agent peut publier directement », avec un texte d'aide qui rappelle que les articles déjà en ligne restent soumis à validation.

- [ ] **Step 1 : tests qui échouent.**
  - `diffContent marks only changed fields`.
  - `body diff is line based`.
  - `diff is announced to screen readers`.
  - `agent sees revision read-only`.
  - `approve shows Révision validée.`.
  - `settings page hidden from agent`.
  - `delete category shows API message`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(admin): validation des révisions, catégories et réglages`.

### Task 12 : Bout en bout, Lighthouse et reports du plan 1

**Files :**
- Modify : `api/src/Identity/Infrastructure/Console/SeedE2eCommand.php` (catégorie et article publié de démonstration), `web/e2e/*`, `web/lighthouserc.json`, `README.md`, `web/src/features/availability/AvailabilityForm.tsx`, `web/scripts/check-api-schema.mjs`
- Create : `web/e2e/articles.spec.ts`, `web/e2e/revisions.spec.ts`

**Interfaces :**
- Consumes : tout ce qui précède.

- [ ] **Step 1 : specs Playwright** (projets `mobile` et `desktop`, sélecteurs par libellés accessibles) :
  - `owner writes, schedules then publishes an article and it appears on /articles` ;
  - `agent edit of a published article becomes a revision and the public page is unchanged until owner approves` ;
  - `agent cannot publish until owner enables the setting` ;
  - `stale edit shows the reload message` (deux onglets) ;
  - `former slug redirects to the new one` ;
  - `layout.spec` : ajouter `/articles`, un article, `/admin/articles` et un formulaire d'article. Remplacer `networkidle` par le marqueur d'hydratation (report).
- [ ] **Step 2 : Lighthouse** sur `/`, `/articles` et l'article de démonstration, avec des seuils inchangés.
- [ ] **Step 3 : reports du plan 1.**
  - `AvailabilityForm` : `aria-invalid` sur les boutons radio quand `status` est en erreur, et le succès annoncé à nouveau à chaque enregistrement.
  - `check-api-schema.mjs` : nettoyage du dossier temporaire même en cas d'échec, et affichage de `result.error`.
- [ ] **Step 4 : README**, section « Piloter le site avec un agent ». Elle explique comment l'agent écrit un article par l'API (jeton personnel, `POST /api/admin/articles`, `PUT` avec `version`, envoi en relecture) et rappelle que ses modifications d'articles en ligne deviennent des révisions.
- [ ] **Step 5 : lancer** la stack e2e, puis `pnpm e2e` et `pnpm lhci`, ainsi que `composer qa` et `pnpm qa`. Attendu : PASS.
- [ ] **Step 6 : commit** `test: e2e des articles et des révisions`.

---

## Couverture de la spec par ce plan

| Spec | Couvert ici | Plan |
|---|---|---|
| §6.1 Articles (liste paginée, filtre par catégorie, page article) | Tasks 7, 9 | 2 |
| §6.3 Articles : statuts, catégories, couverture, Markdown, SEO, date, programmation | Tasks 3–11 | 2 |
| §6.3 Réglage « l'agent peut publier directement » | Tasks 2, 11 | 2 |
| §6.3 Journal : auteur et date de chaque modification | Tasks 1–8 (écran du journal : plan 4) | 2 / 4 |
| §6.4 Révisions avec diff, valider ou rejeter ; droits de l'agent | Tasks 4, 6, 11, 12 | 2 (études de cas et pages fixes : plan 3, même mécanisme) |
| §6.4 Admin pilotable par automatisation | Tasks 10–12 | 2 |
| §8.1 e2e « publication d'un article », « validation d'une révision » ; Lighthouse sur un article | Task 12 | 2 |
| §6.5 Open Graph, JSON-LD, sitemap, 301 WordPress | — | 5 |
