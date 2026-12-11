# Plan 3 — Pages en blocs, réalisations et avis : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** le site public prend son identité visuelle validée (direction C « Signature », accent violet, clair et sombre) et ses pages Accueil, Offre, À propos et Réalisations. Ces pages sont des suites de blocs typés que Jean ou l'agent éditent depuis l'admin ou l'API, sous le même régime de révisions que les articles. Les études de cas et les avis rejoignent l'admin.

**Architecture :**
- **Le mécanisme de révision** du plan 2 sort de l'agrégat `Article`. Il devient un jeu de règles pures dans `Shared/Domain/Revision`, que réutilisent trois agrégats : `Article`, `CaseStudy` (nouveau module `Portfolio`) et `Page` (nouveau module `Pages`). Le module `Reviews` gère les avis ; leur sélection, réservée à Jean, est une action immédiate.
- **Les nouveaux agrégats** stockent leur contenu en `jsonb`, à travers des types Doctrine propres à l'infrastructure, et seuls les champs interrogés (slug, statut, dates) ont leurs colonnes.
- **Côté front**, les pages publiques passent dans un groupe de routes `(site)`, avec un en-tête et un pied de page. Un composant React existe par type de bloc. L'admin gagne un éditeur de blocs piloté par formulaires, sans glisser-déposer.

**Tech Stack :** celle des plans 1 et 2, plus `next/font/google` (Space Grotesk, Inter, JetBrains Mono, auto-hébergées au build). Aucune nouvelle dépendance PHP.

**Spec :** `docs/superpowers/specs/2026-12-10-refonte-jean-marius-fr-design.md` : §6.1 (Accueil, Offre, Réalisations, À propos), §6.3 (études de cas, pages fixes, avis), §6.4 (révisions et actions immédiates), §5 (mobile first), §9 (identité visuelle).

**Références obligatoires :**
- **Maquette validée par Jean :** `.superpowers/maquettes/project/Signature.dc.html`. Elle est hors git ; copiez-la depuis le worktree `plan-3-pages` si elle manque. Canevas : https://claude.ai/artifact/5s7x2RTkAxVViL9QYZgkPw
- **Relectures de la maquette :** `.superpowers/maquettes-review.md`, première et seconde passe, avec la liste des blocs.
- **Reports du plan 1 :** `docs/superpowers/plans/2026-12-10-plan-1-bilan-et-reports.md`.

## Décisions du builder (à relire par Jean)

- **Accent violet** (choix de Jean, 11/12/2026). Le site suit `prefers-color-scheme` et n'a pas de bouton de thème : un bouton demanderait un cookie, sans quoi l'écran clignote au chargement.
- **Les pages fixes sont toujours en ligne.** Elles n'ont ni brouillon ni publication. Une modification de l'agent devient toujours une révision en attente, comme pour un article publié. Jean modifie directement, ou passe par une révision s'il le demande.
- **Quatre pages dans ce plan :** `accueil`, `offre`, `a-propos`, `realisations`. Elles sont créées vides par la migration. Le texte de la page Contact arrive avec le plan 4.
- **Neuf types de blocs :** `hero`, `rich_text`, `steps`, `case_study_highlight`, `checklist`, `references`, `reviews`, `faq`, `cta`. Pas de bloc « chiffres » isolé : les chiffres appartiennent à l'étude de cas, avec leur date et leur source, et le bloc `case_study_highlight` les affiche. C'est la recommandation de la relecture : aucun chiffre n'est retapé dans une page.
- **L'accroche (`hero`)** est le seul `h1` de la page. Elle est forcément en première position, et une page en compte au plus une.
- **Le badge de disponibilité n'apparaît qu'une fois par page,** dans l'en-tête public. L'accroche n'en affiche pas. Le bloc `cta` peut rappeler la disponibilité en une ligne de texte, sans badge. Cela règle le doublon signalé au plan 1.
- **Les études de cas** ont les mêmes états et les mêmes règles que les articles (§6.3) : brouillon, relecture, publication programmable, révisions, anciens slugs redirigés en 308.
- **Les avis :**
  - **Source vérifiable** (décision de Jean, 11/12/2026 : « Les avis clients doivent venir de source fiable, genre sur Malt, Codeur ou mon profil LinkedIn. ») :
    - les sources sont Malt, Codeur et LinkedIn, rien d'autre ;
    - le lien vers l'avis d'origine est obligatoire ;
    - son hôte doit être celui de la plateforme ou l'un de ses sous-domaines (`malt.fr`, `malt.com`, `codeur.com`, `linkedin.com`).
  - **Jean seul affiche un avis sur le site.** L'action est immédiate et tracée dans le journal. L'agent prépare les avis et peut en retirer un du site : retirer ne publie rien.
  - L'agent peut créer des avis et modifier ceux qui ne sont pas affichés. Modifier le texte, l'auteur ou le rôle de l'auteur d'un avis affiché est réservé à Jean, sinon l'agent changerait le site public sans relecture. Retirer un avis, le réécrire puis le remettre en ligne passe donc toujours par Jean.
  - Seul Jean supprime un avis.
  - Les avis affichés sont triés par date de réception, du plus récent au plus ancien.
  - Aucune donnée structurée d'avis n'est produite : Google ne les affiche pas pour un site qui parle de son propre service.
- **Images du Markdown** (décision de Jean : « seulement les miennes ») :
  - Seules les images envoyées dans l'admin (`/media/<empreinte>.<ext>`) sont acceptées, partout où il y a du Markdown : articles, études de cas et blocs.
  - L'API refuse les autres en 422, et le rendu public les retire.
  - Les images des articles WordPress devront être importées comme médias au plan 5.
- **Mémoire des images (P22, correctif avant la production) :**
  - Le plafond passe à **24 mégapixels**.
  - La limite PHP globale redescend à `256M`.
  - Seul le réencodage GD monte la limite à `512M`, sous un verrou de fichier qui sérialise les réencodages, puis la remet à sa valeur dans un `finally`.
- **Une étude de cas utilisée par une page ne peut pas être supprimée** : 422 « Cette étude de cas est utilisée sur une page. ». Si elle est dépubliée, la page publique omet simplement le bloc ou l'élément qui la cite.
- **Pied de page :** la mention « Ce site aussi est maintenu avec des agents IA, sous les mêmes contrôles. », le lien « Code source du site », Malt et la navigation complète. LinkedIn sera ajouté quand Jean donnera l'URL. « Contact » pointe vers `mailto:jean.marius@dyosis.com` jusqu'au plan 4.

**À fournir par Jean, sans bloquer le plan** (saisi dans l'admin) :
- les textes réels ;
- la durée de l'audit ;
- Montelux et la plateforme média ;
- les avis ;
- le portrait ;
- la description d'ArchiLAN ;
- l'URL LinkedIn.

## Global Constraints

Toutes les contraintes des plans 1 et 2 s'appliquent : versions, Deptrac, français et anglais, `Europe/Paris`, `Actor` dans le journal, deux rôles, mobile first, seuils, Conventional Commits avec en-tête et lignes ≤ 100 caractères, aucun tarif, codes d'erreur JSON, rendu Markdown sans HTML brut. En plus :

- **Mots interdits** dans les titres et accroches livrés par le code (seed e2e compris) : « développeur PHP », « Symfony », « full stack », « X ans d'expérience ».
- **Jetons de couleur** (CSS custom properties sur `:root`, redéfinis sous `@media (prefers-color-scheme: dark)`). Les valeurs sont exactes, reprises de la maquette :

| jeton | clair | sombre |
|---|---|---|
| `--bg` | `#F6F7FB` | `#0B1220` |
| `--surface` | `#FFFFFF` | `#111A2B` |
| `--text` | `#12162B` | `#E8EDF4` |
| `--muted` | `#4B5470` | `#B8C4D8` |
| `--line` | `#DCDFEA` | `#22304A` |
| `--control` | `#7E8499` | `#5A6A88` |
| `--accent` / `--focus` | `#4B36C9` | `#A99BFF` |
| `--on-accent` | `#FFFFFF` | `#0B1220` |
| `--ok` / `--ok-bg` / `--ok-text` | `#12805F` / `#E1F4EC` / `#0E6149` | `#3FD3A3` / `#0F2A24` / `#7FE6C4` |
| `--warn` / `--warn-bg` / `--warn-text` | `#B86E00` / `#FBEFD9` / `#7A4A00` | `#F2A541` / `#2E2410` / `#F2C77A` |
| `--neutral` / `--neutral-bg` / `--neutral-text` | `#6B7390` / `#E9EBF2` / `#3A4260` | `#8D9AB5` / `#1A2438` / `#C9D2E3` |
| `--panel` / `--panel-text` / `--panel-muted` / `--panel-line` / `--panel-ok` | `#12162B` / `#E8EDF4` / `#A9B3C8` / `#2A3150` / `#3FD3A3` | `#0B1220` / `#E8EDF4` / `#B8C4D8` / `#22304A` / `#3FD3A3` |
| `--band` / `--band-text` / `--band-border` | `#4B36C9` / `#FFFFFF` / `#4B36C9` | `#111A2B` / `#E8EDF4` / `#A99BFF` |
| `--band-btn` / `--band-btn-text` / `--band-focus` | `#FFFFFF` / `#4B36C9` / `#FFFFFF` | `#A99BFF` / `#0B1220` / `#A99BFF` |

- **Polices :**
  - Space Grotesk 500/700 pour les titres ;
  - Inter 400/500/600 pour le texte ;
  - JetBrains Mono 500/700 pour les sur-titres, le panneau des contrôles et les valeurs chiffrées ;
  - toutes via `next/font`, sous-ensemble `latin`, `display: swap`.
- **Focus :** `:focus-visible { outline: 3px solid var(--focus); outline-offset: 3px }`. Le bandeau d'appel à l'action redéfinit `--focus: var(--band-focus)`.
- **Zones tactiles :** au moins 44 × 44 px partout, y compris le pied de page et les liens en ligne de la bio.
- **Chiffres :** ils sont stockés comme des nombres et formatés par `Intl.NumberFormat('fr-FR')`, ce qui donne des espaces fines insécables. Une unité est séparée par U+202F (« 86,8 % »). Une valeur approchée est préfixée par « ≈ ». Une valeur ne passe jamais à la ligne (`white-space: nowrap`).
- **Liens saisis dans les blocs** (`href`) : chemin du site commençant par `/` ou `#`, `https://…` ou `mailto:…`. Tout le reste est refusé en 422.
- **Messages d'erreur exacts (422)**, en plus de ceux du plan 2 :
  - « Ce champ est obligatoire. »
  - « L'accroche doit être le premier bloc. »
  - « Une seule accroche par page. »
  - « Type de bloc inconnu. »
  - « {n} éléments maximum. »
  - « Au moins un élément. »
  - « Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:. »
  - « Étude de cas introuvable. »
  - « Image introuvable. »
  - « Seules les images du site sont acceptées : envoyez l'image dans l'admin. »
  - « La date ne peut pas être dans le futur. »
  - « Cette étude de cas est utilisée sur une page. »
  - « 24 mégapixels maximum. »
  - « Le lien doit mener à l'avis sur {Malt|Codeur|LinkedIn}. »
- **Libellés des pages :** `accueil` « Accueil », `offre` « Offre », `a-propos` « À propos », `realisations` « Réalisations ».
- **URL publiques :** `/`, `/offre`, `/a-propos`, `/realisations`, `/realisations/[slug]`.
- **Textes de l'admin exacts** (en plus de ceux du plan 2) :
  - navigation : « Pages », « Réalisations », « Avis » ;
  - boutons : « Ajouter un bloc », « Monter », « Descendre », « Supprimer le bloc », « Afficher sur le site », « Retirer du site », « Nouvelle étude de cas », « Nouvel avis » ;
  - messages : « Page enregistrée. », « Étude de cas enregistrée. », « Avis enregistré. », « Avis affiché sur le site. », « Avis retiré du site. ».
- **Audit :** chaque écriture produit un `AuditableEvent` avec acteur, enregistré dans la même transaction. Actions :
  - `page.edited`, `page.revision_saved`, `page.revision_approved`, `page.revision_rejected`, `page.revision_withdrawn` ;
  - `case_study.*` : mêmes noms que `article.*` ;
  - `review.created`, `review.edited`, `review.selected`, `review.unselected`, `review.deleted`.

## Review Focus

1. **L'agent modifie une page fixe** (texte d'un bloc, ordre, ajout ou suppression d'un bloc) : la page publique ne change pas d'un caractère tant que Jean n'a pas validé. Une seconde modification de l'agent complète la même révision. Si Jean et l'agent enregistrent en même temps, le second reçoit 409. *Tests : Tasks 4, 8, 13, 16.*
2. **Contenu étranger ou hostile dans un bloc** (lien `javascript:` dans un bouton, image `https://ailleurs/x.png` dans un texte riche ou une réponse de FAQ, `<script>` dans un titre) : refusé en 422 par l'API, et neutralisé au rendu s'il est déjà en base. *Tests : Tasks 3, 4, 11.*
3. **Une référence disparaît** (étude de cas dépubliée ou programmée, avis retiré, média absent) alors qu'un bloc la cite : la page publique s'affiche sans le bloc ou sans l'élément, jamais en 500. Supprimer une étude de cas utilisée est refusé. *Tests : Tasks 8, 9, 11.*
4. **L'API ne répond pas :** l'accueil affiche une version statique minimale (phrase de positionnement et contact), les autres pages répondent 503, et aucune zone « Disponibilité » vide n'apparaît. *Tests : Tasks 10, 11.*
5. **Téléphone de 360 px en mode sombre :**
   - aucun défilement horizontal ;
   - les chiffres ne se coupent pas ;
   - le menu ouvre bien les quatre pages ;
   - le bouton principal de l'accueil est visible sans défiler à 390 × 664 ;
   - le bouton du bandeau final est lisible.

   *Tests : Tasks 10, 11, 16.*
6. **Avis de source douteuse ou affiché par l'agent :**
   - un lien `https://evilmalt.fr/…` ou `https://malt.fr.evil.com/…` pour une source Malt est refusé en 422 ;
   - changer seulement la source revérifie le lien conservé ;
   - l'agent qui demande l'affichage d'un avis reçoit 403 et rien n'est journalisé ;
   - retirer, réécrire puis remettre en ligne un avis passe toujours par Jean.

   *Tests : Tasks 6, 15, 16.*

---

### Task 1 : Révisions et cycle de publication partagés (refactor sans changement de comportement)

**Files :**
- Create : `api/src/Shared/Domain/Revision/{RevisableContent.php, PendingRevision.php, EditOutcome.php, StaleVersion.php, RevisionRules.php, RevisionStep.php}`, `api/src/Shared/Domain/Publication/PublicationStatus.php`
- Delete : `api/src/Blog/Domain/{PendingRevision.php, EditOutcome.php, StaleVersion.php, ArticleStatus.php}`
- Modify : `api/src/Blog/Domain/{Article.php, ArticleContent.php}`, `api/src/Blog/Infrastructure/Doctrine/{ArticleSideTables.php, mapping/Article.orm.xml}`, every `use` of the deleted classes in `api/src` and `api/tests`, `api/openapi.json`, `web/src/lib/api/schema.d.ts`
- Test : `api/tests/Unit/Shared/Revision/RevisionRulesTest.php` (fake content `FakeContent` in the test file)

**Interfaces :**
- Produces :
  - `interface RevisableContent { public function equals(RevisableContent $other): bool; /** @return list<string> */ public function changedFields(RevisableContent $other): array; public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static; }`. Implementations throw `\LogicException` if `$other` is not of their own class.
  - `/** @template C of RevisableContent */ final readonly class PendingRevision { C $content; string $authorId; ActorRole $authorRole; \DateTimeImmutable $createdAt }`.
  - `EditOutcome` (`applied` | `revision_saved` | `unchanged`) and `StaleVersion` are moved unchanged.
  - `RevisionRules` (static, pure) :
    - `routesToRevision(bool $online, bool $asRevision, Actor $actor): bool` : `$online && ($asRevision || $actor->role === ActorRole::Agent)`.
    - `base(RevisableContent $live, ?PendingRevision $pending, bool $toRevision): RevisableContent`.
    - `edit(RevisableContent $live, ?PendingRevision $pending, RevisableContent $new, bool $toRevision, Actor $actor, \DateTimeImmutable $at): RevisionStep`.
    - `assertOwner(Actor $actor): void` : lève `Forbidden::ownerOnly()`.
  - `final readonly class RevisionStep { EditOutcome $outcome; RevisableContent $live; ?PendingRevision $pending; list<string> $changedFields; bool $withdrawn }`. It carries exactly today's semantics of `Article::edit`:
    - back to the live content: the revision is withdrawn and the outcome is `unchanged` ;
    - no-op : `unchanged` ;
    - revision : it replaces the pending one ;
    - direct edit : `applied`, and the pending revision is rebased, or withdrawn if it now equals the live content.
  - `PublicationStatus` (`draft` « Brouillon », `in_review` « En relecture », `published` « Publié », `unpublished` « Dépublié », `label(): string`) replaces `ArticleStatus`. The values are identical, so no migration is needed.
  - `Article` keeps its public API but delegates to `RevisionRules` ; `formerSlugs` stays in `Article`.

- [ ] **Step 1 : tests qui échouent** (`RevisionRulesTest`, against a two-field `FakeContent`) :
  - `testAgentOnOnlineContentRoutesToRevision`, `testOwnerOnOnlineContentAppliesUnlessAsked`, `testOfflineContentNeverRoutesToRevision` ;
  - `testRevisionReplacesPendingAndReportsChangedFields` ;
  - `testReturningToLiveContentWithdrawsRevision` (`outcome` unchanged, `withdrawn` true) ;
  - `testNoOpIsUnchangedWithoutWithdrawal` ;
  - `testDirectEditRebasesPendingRevision` : the revision keeps its own value on a conflicting field, and takes the new value elsewhere ;
  - `testDirectEditWithdrawsRevisionThatCaughtUp` ;
  - `testAssertOwnerRejectsAgent`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL (classes absentes).
- [ ] **Step 3 : implémenter** `RevisionRules`, en déplaçant la logique de `Article::edit`/`rebaseRevision`/`withdrawRevision`. Ensuite, réécrire `Article` sur ces règles et déplacer les classes. `ArticleContent implements RevisableContent`.
- [ ] **Step 4 : lancer** `composer qa`, `composer openapi:dump`, `pnpm api:generate` puis `pnpm qa`. Attendu : PASS. **Tous les tests Blog existants passent sans modification de leurs assertions** (seuls les `use` changent), MSI ≥ 85 % sur `Shared/Domain/Revision`.
- [ ] **Step 5 : commit** `refactor(api): règles de révision et statuts de publication partagés`.

### Task 2 : Images de 24 mégapixels au plus, mémoire bornée au réencodage (P22)

**Files :**
- Modify : `api/src/Media/Application/{UploadMediaHandler.php, InvalidUpload.php}`, `api/src/Media/Infrastructure/GdImageSanitizer.php`, `api/config/services.yaml`, `api/Dockerfile` (`memory_limit=256M` and its comment), `README.md` (« 24 mégapixels »)
- Test : `api/tests/Api/Media/MediaTest.php`, `api/tests/Unit/Media/GdImageSanitizerTest.php`

**Interfaces :**
- Produces :
  - `UploadMediaHandler::MAX_PIXELS = 24_000_000`. Above that, `InvalidUpload::tooManyPixels()` is raised with the message « 24 mégapixels maximum. ». It is checked on the header, before any decoding. `MAX_PIXELS_PER_SIDE` stays at 8000.
  - `GdImageSanitizer::__construct(string $lockFile, string $memoryLimit = '512M')`. The `lockFile` is `%kernel.project_dir%/var/locks/media-sanitize.lock` and its directory is created if missing.
  - `sanitize()` :
    - takes an exclusive `flock` (blocking) on the lock file ;
    - saves `ini_get('memory_limit')` and calls `ini_set('memory_limit', $memoryLimit)` ;
    - decodes, rotates and encodes ;
    - in a `finally`, calls `imagedestroy`, restores the old limit and releases the lock.

- [ ] **Step 1 : tests qui échouent.**
  - `testTwentyFiveMegapixelsIsRefusedWithMessage` : PNG 5000 × 5000, généré par `ImageFixtures` ; 422 « 24 mégapixels maximum. » ; aucun fichier écrit.
  - `testTwentyFourMegapixelsIsAccepted` : 6000 × 4000.
  - `testMemoryLimitIsRestoredAfterSanitize` et `testMemoryLimitIsRestoredWhenDecodingFails` : `ini_get('memory_limit')` est identique avant et après, y compris sur exception.
  - `testLockIsReleased` : un second `flock(LOCK_EX | LOCK_NB)` sur le fichier réussit après `sanitize()`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `fix(media): 24 mégapixels maximum et mémoire relevée au seul réencodage`.

### Task 3 : Markdown — seules les images du site

**Files :**
- Create : `api/src/Shared/Domain/Markdown/MarkdownImages.php`, `api/src/Shared/Application/{MediaCatalog.php, SiteImages.php}`
- Delete : `api/src/Blog/Application/MediaCatalog.php` (moved to Shared)
- Modify : `api/src/Media/Infrastructure/MediaCatalogAdapter.php`, `api/src/Blog/Application/ContentReferences.php`, `web/src/features/blog/markdownUrls.ts`, `api/deptrac.yaml`
- Test : `api/tests/Unit/Shared/Markdown/MarkdownImagesTest.php`, `api/tests/Api/Blog/AdminArticlesTest.php`, `web/src/features/blog/markdownUrls.test.ts`, `web/src/features/blog/Markdown.test.tsx`

**Interfaces :**
- Produces :
  - `MarkdownImages::sources(string $markdown): list<string>`. It returns the URL of every image: inline `![alt](url "titre")`, `![alt](<url>)`, and reference-style `![alt][ref]` / `![ref]` resolved through the definitions `[ref]: url`. Code blocks and code spans are ignored.
  - `MediaCatalog` (in `Shared\Application`) :
    - `exists(string $mediaId): bool` ;
    - `publicUrl(string $mediaId): ?string` ;
    - `existsAtPublicUrl(string $url): bool` : true only for `^/media/[a-f0-9]{32}\.(jpg|png|webp)$` whose file is a known media.
  - `SiteImages::violations(string $field, string $markdown): list<array{field: string, message: string}>`. It returns one violation per foreign or unknown image, with the message « Seules les images du site sont acceptées : envoyez l'image dans l'admin. ».
  - `ContentReferences` applies `SiteImages` to `body`.
  - Front : `safeImageUrl(url)` only keeps `^/media/[a-f0-9]{32}\.(jpg|png|webp)$`. Any other value, `https:` included, becomes `""` and the image is not rendered.

- [ ] **Step 1 : tests qui échouent.**
  - `MarkdownImagesTest` :
    - inline, angle brackets, title, reference style and collapsed reference ;
    - an image inside a fenced block and inside `` `code` `` is ignored ;
    - a plain link `[x](https://…)` is not an image.
  - `testArticleBodyWithForeignImageGets422` (`![x](https://example.com/a.png)` → violation `body`) and `testArticleBodyWithOwnMediaIsAccepted`.
  - Front : `safeImageUrl rejects https and unknown paths`, `Markdown drops external image`.
- [ ] **Step 2 : lancer** `composer qa:tests` et `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Deptrac : `Shared.Application` may be used by every module's `Application`.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(content): seules les images du site dans le markdown`.

### Task 4 : Domaine Pages — page fixe, blocs typés, révisions

**Files :**
- Create :
  - `api/src/Pages/Domain/{Page.php, PageKey.php, PageContent.php, PageEvent.php, PageRepository.php, PageNotFound.php, InvalidPage.php}`
  - `api/src/Pages/Domain/Block/{Block.php, BlockType.php, Blocks.php, Hero.php, RichText.php, Steps.php, CaseStudyHighlight.php, Checklist.php, References.php, ReviewsSelection.php, Faq.php, CallToAction.php}`
  - `api/src/Shared/Domain/Link.php` (reused by Portfolio in Task 5)
- Test : `api/tests/Unit/Pages/{PageContentTest.php, BlocksTest.php, PageRevisionTest.php}`

**Interfaces :**
- Produces :
  - `PageKey` : enum `Accueil = 'accueil'`, `Offre = 'offre'`, `APropos = 'a-propos'`, `Realisations = 'realisations'`, with `label()` (Global Constraints).
  - `PageContent implements RevisableContent` (readonly) : `?string $seoTitle` (≤ 70), `string $description` (≤ 160, may be empty), `Blocks $blocks`. It also provides :
    - `withChanges(array $fields): self`, with the keys `seoTitle`, `description`, `blocks` ;
    - `violations(): list<array{field, message}>`, with field paths of the form `blocks[2].items[0].title` ;
    - `changedFields()`, which returns `seoTitle`, `description` and `blocks[<id>]` for each block added, removed, moved or changed ;
    - `rebase()` : field by field for `seoTitle` and `description`, and as a whole for `blocks`. The list is replaced if it changed on both sides.
  - `Blocks` : ordered list of `Block`, at most **30**.
    - Every block has an `id` (UUID, unique within the page) and a `BlockType`.
    - `hero` may only be at index 0 (« L'accroche doit être le premier bloc. ») and only once (« Une seule accroche par page. »).
    - `Blocks::fromArray(list<array<string,mixed>>)` refuses an unknown type with « Type de bloc inconnu. ».
    - `toArray()` returns the canonical form used for persistence, the API and `equals`.
  - Block fields. Every text is trimmed; « md » means Markdown subject to Task 3. Messages come from the Global Constraints.

| type | champs |
|---|---|
| `hero` | `eyebrow?` ≤ 80 · `title` ≤ 160 · `lead` ≤ 400 · `primaryCta: Link` · `secondaryCta?: Link` · `portrait?: {mediaId, alt ≤ 200}` · `bio?` md ≤ 300 |
| `rich_text` | `title?` ≤ 120 · `body` md ≤ 20 000 |
| `steps` | `title` ≤ 120 · `numbered: bool` · `items` 1–6 `{label?` ≤ 40 · `title` ≤ 120 · `text` ≤ 400`}` |
| `case_study_highlight` | `eyebrow?` ≤ 40 · `caseStudyId` · `title?` ≤ 120 (sinon titre de l'étude) · `intro?` md ≤ 1 000 (sinon résumé de l'étude) · `quote?` ≤ 300 · `checklist?: {title ≤ 80, items 1–8 ≤ 120, footnote? ≤ 200}` · `links` 0–3 `Link` |
| `checklist` | `title` ≤ 80 · `items` 1–8 ≤ 120 · `footnote?` ≤ 200 |
| `references` | `title` ≤ 120 · `items` 1–4 `{period?` ≤ 40 · `title` ≤ 80 · `text` ≤ 300 · `caseStudyId?}` · `footnote?` ≤ 200 |
| `reviews` | `title` ≤ 120 · `max` 1–6 |
| `faq` | `title` ≤ 120 · `items` 1–20 `{question` ≤ 200 · `answer` md ≤ 2 000`}` |
| `cta` | `title` ≤ 120 · `text?` md ≤ 600 · `button: Link` · `secondary?: Link` · `showAvailability: bool` |

  - `Link` : `label` ≤ 40, required ; `href` ≤ 500, validated according to the Global Constraints.
  - `Page::create(PageKey $key, \DateTimeImmutable $at): self` creates a page with empty content and version 1. It is used by the migration only.
  - `Page::edit(array $changes, int $expectedVersion, Actor $actor, bool $asRevision, \DateTimeImmutable $at): EditOutcome`, with `online = true` passed to `RevisionRules`. Also `approveRevision(int $expectedVersion, Actor, at)`, `rejectRevision(int $expectedVersion, Actor, at)` and the accessors `key()`, `version()`, `content()`, `pendingRevision()`, `updatedAt()`.
  - `PageRepository` : `get(PageKey): Page` (lève `PageNotFound`), `all(): list<Page>`, `save(Page): void`, `pagesUsingCaseStudy(string $caseStudyId): list<PageKey>` (contenu en ligne **ou** révision en attente).

- [ ] **Step 1 : tests qui échouent.**
  - `BlocksTest` :
    - a hero at index 1 is refused ;
    - two heroes are refused ;
    - 31 blocks give « 30 éléments maximum. » ;
    - an unknown type is refused ;
    - two identical ids are refused ;
    - `href` `javascript:alert(1)` and `ftp://x` are refused, while `/offre`, `#preuve`, `https://github.com/ArchiLAN-dev` and `mailto:jean.marius@dyosis.com` are accepted ;
    - `steps` without items gives « Au moins un élément. » ;
    - a 7th item gives « 6 éléments maximum. » ;
    - the violation path is `blocks[1].items[0].title`.
  - `PageContentTest` :
    - `toArray`/`fromArray` round trip ;
    - `changedFields` reports `blocks[<id>]` for a moved block and for an edited block, and nothing for an untouched block ;
    - `equals` is insensitive to the order of the JSON keys.
  - `PageRevisionTest` :
    - `testAgentEditBecomesRevisionAndLiveIsUntouched` ;
    - `testSecondAgentEditBuildsOnPendingRevision` : moving the block then editing it gives one revision carrying both changes ;
    - `testOwnerEditAppliesDirectly` ;
    - `testOwnerAsRevision` ;
    - `testStaleVersion` ;
    - `testAgentCannotApprove` ;
    - `testApproveReplacesLiveContent` ;
    - `testEveryWriteRecordsAuditableEventWithActor`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Un bloc est un objet valeur immuable par type (`final readonly`), construit par `Block::fromArray`. Deptrac : nouveau module `Pages` (trois couches, même règle que les autres).
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS, MSI ≥ 85 % sur `Pages/Domain`.
- [ ] **Step 5 : commit** `feat(pages): domaine des pages fixes en blocs, avec révisions`.

### Task 5 : Domaine Portfolio — études de cas

**Files :**
- Create : `api/src/Portfolio/Domain/{CaseStudy.php, CaseStudyContent.php, Figure.php, CaseStudyEvent.php, CaseStudyRepository.php, CaseStudyNotFound.php, InvalidCaseStudy.php}`
- Modify : `api/src/Blog/Domain/Slug.php`, moved to `api/src/Shared/Domain/Slug.php` together with the exception it raises (`InvalidSlug`, from which `InvalidArticle` and `InvalidCaseStudy` take the violation)
- Test : `api/tests/Unit/Portfolio/{CaseStudyContentTest.php, CaseStudyLifecycleTest.php, CaseStudyRevisionTest.php}`

**Interfaces :**
- Produces :
  - `CaseStudyContent implements RevisableContent` (readonly) :
    - `title` ≤ 120 ;
    - `seoTitle?` ≤ 70 ;
    - `slug: Slug` ;
    - `description` ≤ 160 (required to publish) ;
    - `client?` ≤ 80 ;
    - `period?` ≤ 40 ;
    - `role?` ≤ 80 ;
    - `summary` ≤ 300 (required to publish) ;
    - `body` md ≤ 100 000 (required to publish) ;
    - `stack` : list ≤ 20 of strings ≤ 40 ;
    - `figures` : list ≤ 8 of `Figure` ;
    - `coverMediaId?` and `coverAlt?` ≤ 200, with the same rule as articles ;
    - `links` : list ≤ 5 of `App\Shared\Domain\Link` (Task 4).

    It also provides `withChanges`, `violations(bool $forPublication)`, `equals`, `changedFields` and `rebase`.
  - `Figure` (readonly) :
    - `value: int|float`, finite, |value| ≤ 1e12, at most 2 decimals ;
    - `unit?` ≤ 8 ;
    - `approximate: bool` ;
    - `label` ≤ 80, required ;
    - `asOf` : date `Y-m-d`, not after the edit date, otherwise « La date ne peut pas être dans le futur. » ;
    - `sourceUrl?` : `https://` only.
  - `CaseStudy` has the same API as `Article` (Task 1) : `create`, `submitForReview`, `backToDraft`, `publish(Actor, bool $agentCanPublish, ?publishedAt, at)`, `unpublish`, `markDeleted`, `edit`, `approveRevision`, `rejectRevision`, `isVisibleAt`, `formerSlugs`. Its events are `case_study.*`, and its transition messages say « l'étude de cas ».
  - `CaseStudyRepository` :
    - `get` ;
    - `save` ;
    - `remove` ;
    - `slugTaken(Slug, ?string $exceptId)` ;
    - `findVisible(\DateTimeImmutable $now): list<CaseStudy>`, sorted by `publishedAt` descending ;
    - `findVisibleBySlug(string, now)`, which accepts a former slug ;
    - `findVisibleById(string $id, now): ?CaseStudy` ;
    - `findForAdmin(?PublicationStatus)`.

- [ ] **Step 1 : tests qui échouent.**
  - `CaseStudyContentTest` :
    - publishing without summary or body gives the violations ;
    - a figure dated tomorrow is refused ;
    - `value` 1.234 is refused ;
    - `sourceUrl` `http://` is refused ;
    - a 9th figure is refused.
  - `CaseStudyLifecycleTest` : the same scenarios as `ArticleLifecycleTest`, which also serves as the model.
  - `CaseStudyRevisionTest` :
    - an agent edit of a published case study leaves `content()` untouched ;
    - approving changes the slug and keeps the old one in `formerSlugs`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Nouveau module `Portfolio` dans Deptrac.
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS, MSI ≥ 85 % sur `Portfolio/Domain`.
- [ ] **Step 5 : commit** `feat(portfolio): domaine des études de cas`.

### Task 6 : Module Reviews — avis clients, sélection immédiate

**Files :**
- Create : `api/src/Reviews/{Domain/{Review.php, ReviewContent.php, ReviewSource.php, ReviewEvent.php, ReviewRepository.php, ReviewNotFound.php, InvalidReview.php}, Application/*, Infrastructure/{Doctrine/*, Http/Admin/*}}`, migration
- Test : `api/tests/Unit/Reviews/ReviewTest.php`, `api/tests/Integration/Reviews/ReviewRepositoryTest.php`, `api/tests/Api/Reviews/AdminReviewsTest.php`

**Interfaces :**
- Produces :
  - `ReviewContent` :
    - `text` ≤ 1 000, required ;
    - `author` ≤ 80, required ;
    - `authorRole?` ≤ 120 ;
    - `source: ReviewSource` (`malt`, `codeur`, `linkedin`), required, with `label()` « Malt », « Codeur », « LinkedIn » ;
    - `sourceUrl` ≤ 500, required (« Ce champ est obligatoire. ») : a valid `HttpsUrl` whose host is the platform's domain or a subdomain of it, case-insensitive (malt : `malt.fr`, `malt.com` ; codeur : `codeur.com` ; linkedin : `linkedin.com`). `evilmalt.fr` and `malt.fr.evil.com` are refused. A mismatch gives 422 on `sourceUrl` « Le lien doit mener à l'avis sur {Malt|Codeur|LinkedIn}. ». Changing `source` alone re-validates the existing URL ;
    - `rating?` : 1–5 ;
    - `receivedOn?` : date, not in the future.
  - `Review` :
    - `create(id, ReviewContent, Actor, at)` ;
    - `edit(array $changes, int $expectedVersion, Actor, at)` : raises `Forbidden` if the review is selected, the actor is the agent, and `text`, `author` or `authorRole` change ;
    - `select(Actor, at)` : owner only (`Forbidden::ownerOnly()`, checked before the state), immediate, no-op if already selected (no event) ;
    - `unselect(Actor, at)` : immediate for both roles (removing publishes nothing), no-op if not selected (no event) ;
    - `markDeleted(Actor, at)` : owner only ;
    - `isSelected()`, `version()`.
  - `ReviewRepository` : `get`, `save`, `remove`, `all(): list<Review>` (from the most recent `receivedOn` to the oldest, nulls last, then `createdAt`), `selected(int $limit): list<Review>` (same order).
  - Routes under `/api/admin`, open to the owner and the agent unless noted :
    - `GET /reviews` → `ReviewView[]` `{id, version, selected, content: {...}, createdAt, updatedAt}` ;
    - `POST /reviews` → 201 ;
    - `PUT /reviews/{id}` `{version, changes}` → 200 ;
    - `POST /reviews/{id}/select` (owner, 403 for the agent) and `POST /reviews/{id}/unselect` → 200 `ReviewView` ;
    - `DELETE /reviews/{id}` (owner) → 204.
  - Port for Pages : `App\Pages\Application\SelectedReviews { /** @return list<PublicReview> */ public function selected(int $limit): array; }`, implemented by `App\Reviews\Infrastructure\PagesSelectedReviews`. `PublicReview` lives in `Pages\Application` : `{text, author, authorRole, source, sourceUrl, rating}`.

- [ ] **Step 1 : tests qui échouent.**
  - `testOwnerSelectsReviewImmediatelyAndItIsAudited`.
  - `testAgentCannotSelect` → 403.
  - `testSourceUrlIsRequiredAndMustLeadToTheSource` (host per platform, suffix tricks, `source` changed alone).
  - `testAgentCannotEditTextOfSelectedReview` → 403.
  - `testAgentCanEditUnselectedReview`.
  - `testAgentCannotDelete`.
  - `testSelectedOrderIsReceivedOnDesc`.
  - `testStaleVersion409`.
  - `testRatingSixGets422`.
  - Ajouter les routes à `OpenApiConformanceTest`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Colonnes typées : un avis est petit et aucun champ n'est imbriqué. Régénérer `openapi.json` et le client typé.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(reviews): avis clients et sélection immédiate`.

### Task 7 : Persistance Pages et Portfolio

**Files :**
- Create :
  - `api/src/Pages/Infrastructure/Doctrine/{DoctrinePageRepository.php, PageContentType.php, PagePendingRevisionType.php, mapping/Page.orm.xml}` ;
  - `api/src/Portfolio/Infrastructure/Doctrine/{DoctrineCaseStudyRepository.php, CaseStudyContentType.php, CaseStudyPendingRevisionType.php, mapping/CaseStudy.orm.xml}` ;
  - a migration that creates `pages` and `case_studies` and inserts the 4 pages with empty content.
- Test : `api/tests/Integration/Pages/PageRepositoryTest.php`, `api/tests/Integration/Portfolio/CaseStudyRepositoryTest.php`

**Interfaces :**
- Produces :
  - **`pages`** :
    - `key` (PK, `varchar(32)`) ;
    - `content` (`jsonb`, type `page_content`) ;
    - `pending_revision` (`jsonb` nullable, type `page_pending_revision`, which holds the content plus `authorId`, `authorRole` and `createdAt`) ;
    - `version` (verrou optimiste) ;
    - `updated_at`.
  - **`case_studies`** :
    - `id` (guid) ;
    - `status` ;
    - `slug` (`varchar(100)`, unique) ;
    - `published_at` ;
    - `content` (`jsonb`) ;
    - `pending_revision` (`jsonb` nullable) ;
    - `former_slugs` (`jsonb`, list) ;
    - `version` ;
    - `created_at` and `updated_at` ;
    - index `(status, published_at)`.

    The `slug` column duplicates `content.slug` for the unique index and the lookups. The repository keeps them identical.
  - Custom DBAL types live in the infrastructure. The domain only knows `fromArray`/`toArray`. A JSON document that cannot be read raises a `\RuntimeException` naming the table and the id; it is never silently replaced.
  - `slugTaken` checks live slugs, the slugs of pending revisions (a `jsonb` lookup) and former slugs.
  - `pagesUsingCaseStudy` : a `jsonb` lookup over `content` and `pending_revision`, covering the `case_study_highlight.caseStudyId` and `references.items[].caseStudyId` fields.

- [ ] **Step 1 : tests qui échouent.**
  - `testPageRoundTripKeepsBlocksOrderAndPendingRevision`.
  - `testConcurrentPageSaveThrowsStaleVersion` : two EntityManager instances.
  - `testMigrationCreatesTheFourPages`.
  - `testPagesUsingCaseStudyFindsLiveAndPendingReferences`.
  - `testCaseStudyRoundTrip`.
  - `testFindVisibleExcludesScheduledAndDrafts`.
  - `testFindVisibleBySlugResolvesFormerSlug`.
  - `testSlugTakenIncludesPendingAndFormer`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** `composer qa:doctrine` reste vert ; la migration se joue sur une base vierge.
- [ ] **Step 4 : lancer** `composer qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(pages,portfolio): persistance des pages et des études de cas`.

### Task 8 : API d'administration Pages et Portfolio

**Files :**
- Create :
  - `api/src/Pages/Application/*` (`EditPage`, `ApprovePageRevision`, `RejectPageRevision`, `PageAdminView`, `PageReferences`) ;
  - `api/src/Pages/Infrastructure/Http/Admin/*` ;
  - `api/src/Portfolio/Application/*` (one command and one handler per action, `CaseStudyAdminView`, `CaseStudyReferences`, port `CaseStudyUsage`) ;
  - `api/src/Portfolio/Infrastructure/Http/Admin/*` ;
  - `api/src/Pages/Infrastructure/PortfolioCaseStudyUsage.php` (implements `CaseStudyUsage`) ;
  - `api/src/Portfolio/Infrastructure/PagesCaseStudyCatalog.php` (implements `Pages\Application\CaseStudyCatalog`).
- Test : `api/tests/Api/Pages/AdminPagesTest.php`, `api/tests/Api/Portfolio/AdminCaseStudiesTest.php`, `OpenApiConformanceTest`

**Interfaces :**
- Consumes : Tasks 1 to 7, `CurrentActor`, `AgentPublishingPolicy`, `SiteImages`, `MediaCatalog`.
- Produces (sous `/api/admin`) :
  - `GET /pages` → `[{key, label, updatedAt, hasPendingRevision}]`, dans l'ordre de `PageKey`.
  - `GET /pages/{key}` → `PageAdminView` `{key, label, version, content: {seoTitle, description, blocks}, pendingRevision: {content, authorRole, createdAt} | null, updatedAt}`.
  - `PUT /pages/{key}` `{version, changes: {seoTitle?, description?, blocks?}, asRevision?}` → `{outcome, page}`.
  - `POST /pages/{key}/revision/approve` and `/reject` `{version}`, owner only.
  - `PageReferences::violations(Blocks): list<violation>`, applied to the new content :
    - `caseStudyId` that does not exist (any status) : « Étude de cas introuvable. » ;
    - `portrait.mediaId` that does not exist : « Image introuvable. » ;
    - every Markdown field passes through `SiteImages`.
  - `/case-studies`, the mirror of `/articles` in plan 2, Task 6 : `GET`, `POST`, `GET {id}`, `PUT {id}`, `submit-for-review`, `back-to-draft`, `publish`, `unpublish`, `revision/approve`, `revision/reject`, `DELETE`.
    - `DELETE` on a case study used by a page : 422 « Cette étude de cas est utilisée sur une page. ».
    - Same error codes as the articles.
    - 422 fields : those of `CaseStudyContent`, with paths `figures[i].…` and `links[i].…`.
  - Port `Pages\Application\CaseStudyCatalog` :
    - `exists(string $id): bool` ;
    - `visibleSummary(string $id, \DateTimeImmutable $now): ?PublicCaseStudySummary`, with `{slug, title, summary, figures: list<{value, unit, approximate, label, asOf, sourceUrl}>}`.

- [ ] **Step 1 : tests qui échouent.**
  - `testAgentEditOfPageReturnsRevisionSavedAndLiveUnchanged`.
  - `testOwnerApprovesPageRevision`, `testAgentApproveGets403`.
  - `testStalePageVersionGets409`.
  - `testBlockWithJavascriptHrefGets422` (field `blocks[0].primaryCta.href`).
  - `testRichTextWithForeignImageGets422`.
  - `testUnknownCaseStudyInHighlightGets422`.
  - `testHeroNotFirstGets422`.
  - Case studies :
    - `testAgentCreatesSubmitsAndCannotPublishUntilSettingEnabled` ;
    - `testAgentEditOfPublishedCaseStudyIsRevision` ;
    - `testDeleteCaseStudyUsedByPageGets422` ;
    - `testEveryWriteIsAuditedWithActorRole`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Chaque action et son événement d'audit s'exécutent dans une seule transaction. Régénérer `openapi.json` et le client typé.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(pages,portfolio): api d'administration des pages et des études de cas`.

### Task 9 : API publique Pages et Portfolio

**Files :**
- Create :
  - `api/src/Pages/Application/{GetPublicPage.php, PublicPageView.php, PublicBlocks.php}` and `api/src/Pages/Infrastructure/Http/PublicApi/*` ;
  - `api/src/Portfolio/Application/{ListPublishedCaseStudies.php, GetPublishedCaseStudy.php, PublicCaseStudyView.php, PublicCaseStudySummaryView.php}` and `api/src/Portfolio/Infrastructure/Http/PublicApi/*`.
- Test : `api/tests/Api/Pages/PublicPagesTest.php`, `api/tests/Api/Portfolio/PublicCaseStudiesTest.php`

**Interfaces :**
- Produces :
  - `GET /api/pages/{key}` → `{key, seoTitle, description, blocks: PublicBlock[]}`. An unknown key returns 404. Each `PublicBlock` is the live block with its references resolved at the request time `now` :
    - `case_study_highlight` gets `caseStudy: {slug, title, summary, figures, asOf}`, where `asOf` is the oldest `asOf` among the figures. The block is **omitted** if the case study is not visible.
    - `references` : `items[].caseStudySlug` is set only if the case study is visible.
    - `reviews` gets `reviews: PublicReview[]`, at most `max`. The block is omitted if there are none.
    - `hero.portrait` gets `{url, alt}`. The portrait is omitted if the media is missing.
  - The pending revision is **never** returned.
  - `GET /api/case-studies` → `PublicCaseStudySummaryView[]` `{slug, title, summary, client, period, role, stack, cover, publishedAt}`.
  - `GET /api/case-studies/{slug}` → the summary plus `seoTitle`, `description`, `body`, `figures` and `links`. `slug` is the canonical slug. A case study that is missing or not visible returns 404.

- [ ] **Step 1 : tests qui échouent.**
  - `testPendingPageRevisionNeverLeaks`.
  - `testHighlightOfScheduledCaseStudyIsOmittedThenAppearsAtPublishedAt` : MockClock à 09:59 puis 10:00, heure de Paris.
  - `testReferenceToUnpublishedCaseStudyHasNoSlug`.
  - `testReviewsBlockListsSelectedOnlyAndOmitsWhenNone`.
  - `testUnknownPageKeyGets404`.
  - `testCaseStudyFormerSlugReturnsCanonical`.
  - `testDraftCaseStudyIsInvisible`.
- [ ] **Step 2 : lancer** `composer qa:tests`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Régénérer `openapi.json` et le client typé ; `PublicBlock` est un `oneOf` discriminé par `type`.
- [ ] **Step 4 : lancer** `composer qa` puis `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(pages,portfolio): api publique des pages et des études de cas`.

### Task 10 : Identité visuelle et gabarit public (route groups, en-tête, pied, thème)

**Files :**
- Create :
  - `web/src/app/(site)/layout.tsx`, which receives `/`, `/articles/**` and the future public pages ;
  - `web/src/features/site/{SiteHeader.tsx, MobileMenu.tsx, SiteFooter.tsx, navigation.ts, fonts.ts}` and their `.module.css` ;
  - `web/src/styles/tokens.css`.
- Modify :
  - `web/src/app/layout.tsx` : `html` and `body`, fonts, tokens, skip link, **no header** ;
  - move `web/src/app/{page.tsx, articles/**}` under `web/src/app/(site)/` ;
  - `web/src/app/globals.css` ;
  - `web/src/features/availability/AvailabilityBadge.tsx` and its CSS.
- Test : `web/src/features/site/*.test.tsx`, `web/src/features/availability/AvailabilityBadge.test.tsx`, `web/e2e/layout.spec.ts`

**Interfaces :**
- Produces :
  - `navigation.ts` : `PRIMARY_NAV = [{href: "/offre", label: "Offre"}, {href: "/realisations", label: "Réalisations"}, {href: "/articles", label: "Articles"}, {href: "/a-propos", label: "À propos"}]` and `CONTACT = {href: "mailto:jean.marius@dyosis.com", label: "Contact"}`.
  - `SiteHeader` (server) :
    - « Jean Marius » logo, linking to `/` with `aria-current="page"` on the home page ;
    - `AvailabilityBadge` in compact form ;
    - full nav from `min-width: 48rem` ;
    - below that, a highlighted « Contact » link plus `MobileMenu`.
  - `MobileMenu` (client) : a « Menu » button (label « Fermer » when open) with `aria-expanded` and `aria-controls="menu-mobile"`, which opens `<nav id="menu-mobile" aria-label="Navigation principale">` with the 4 links, each 48 px tall. Escape and a click on a link close it.
  - `SiteFooter` :
    - the mention « Ce site aussi est maintenu avec des agents IA, sous les mêmes contrôles. » ;
    - the links « Code source du site » (`https://github.com/MasterKafey/jean-marius.fr`) and « Malt » (`https://www.malt.fr/profile/jeanmarius`) ;
    - a second `<nav aria-label="Pied de page">` repeating `PRIMARY_NAV` and `CONTACT`, which keeps the site navigable without JavaScript.
  - Root layout : `<a href="#contenu" class="skip-link">Aller au contenu</a>`. Each page renders `<main id="contenu">`.
  - `/admin/**` stays outside `(site)` : no public header and no badge in the admin (Plan 1 carry-over).
  - `AvailabilityBadge` :
    - three variants, by token: `available` → `--ok*`, `from_date` → `--warn*`, `on_mission` → `--neutral*` ;
    - the text is unchanged from Plan 1, and the colour is never the only carrier of meaning ;
    - if the API does not respond it renders **nothing**, with no empty wrapper (Plan 1 carry-over) ;
    - the `Disponibilité` section of the old home page disappears.

- [ ] **Step 1 : tests qui échouent.**
  - `badge renders nothing and no labelled region when API is down`.
  - `badge variant class matches status`.
  - `mobile menu toggles aria-expanded and exposes four links`.
  - `footer nav lists every page and Contact`.
  - `admin pages render without the public header` : rendu du layout admin, aucun `site-header`.
  - `layout.spec` :
    - in `mobile` (360 px) and `desktop`, in both `colorScheme: 'light'` and `'dark'` ;
    - no horizontal scroll ;
    - every link and button is at least 44 px ;
    - the skip link is focusable and leads to `#contenu`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** CSS mobile first, avec les jetons des Global Constraints et `font-variant-numeric: tabular-nums` sur les chiffres.
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(web): identité visuelle, en-tête, pied de page et thème sombre`.

### Task 11 : Blocs publics et pages Accueil, Offre, À propos

**Files :**
- Create :
  - `web/src/features/pages/{getPage.ts, BlockList.tsx, formatFigure.ts}` ;
  - `web/src/features/pages/blocks/{Hero.tsx, RichText.tsx, Steps.tsx, CaseStudyHighlight.tsx, Checklist.tsx, References.tsx, Reviews.tsx, Faq.tsx, CallToAction.tsx}` and their CSS ;
  - `web/src/app/(site)/{page.tsx, offre/page.tsx, a-propos/page.tsx}` ;
  - `web/src/app/(site)/error.tsx`.
- Modify : `web/src/features/blog/Markdown.tsx` (prop `headingBase: 2 | 3`, défaut 2)
- Test : `web/src/features/pages/**/*.test.tsx`, `web/src/features/pages/formatFigure.test.ts`

**Interfaces :**
- Consumes : Task 9 (`GET /api/pages/{key}`), Task 10 (gabarit).
- Produces :
  - `getPage(key): Promise<PublicPage | null>` follows `getAvailability` : `no-store`, 2 s timeout, `null` on failure.
  - `BlockList({blocks})` renders one component per `type`. Headings are decided by the renderer: hero `h1`, block title `h2`, item title `h3`, block Markdown with `headingBase` 3. Heading `id`s are derived from the block id.
  - `formatFigure({value, unit, approximate})` follows the Global Constraints. Examples : `1142` → « 1 142 » (U+202F), `86.84` with unit `%` → « 86,84 % », approximate `170` → « ≈ 170 ».
  - `CaseStudyHighlight` :
    - on desktop (from 64rem), two columns: intro, figures `dl`, quote and links on the left ; `checklist` as a `figure` with `figcaption` and `ul role="list"`, sticky, on the right ;
    - on mobile, in the order: title, intro, figures, checklist, quote, links ;
    - a line « Chiffres au {date longue}. » followed by the link « Lire l'étude de cas » to `/realisations/{slug}`, plus the block's links ;
    - figures in a `dl` (`dt` label, `dd` value), shown value first through CSS.
  - `CallToAction` : a `--band` band. With `showAvailability`, it shows the availability label as a line of text, never as a badge.
  - `Reviews` : `figure` with `blockquote` and `figcaption` « {author}, {authorRole} · {source} ». No JSON-LD.
  - Pages : `/` reads `accueil`, `/offre` reads `offre`, `/a-propos` reads `a-propos`. `generateMetadata` uses `seoTitle ?? <default label>` and `description`.
    - **API down :** `/` renders a static fallback (`h1` « J'installe l'ingénierie assistée par agents dans les équipes produit. », the lead « Avec une qualité outillée et non promise. », plus a « Me contacter » link to `mailto:`) with a 200 status. `/offre` and `/a-propos` throw an error, and `error.tsx` displays « Cette page est momentanément indisponible. ».

- [ ] **Step 1 : tests qui échouent.**
  - `renders one h1 from hero and h2 for block titles`.
  - `rich text headings start at h3`.
  - `highlight omits nothing when complete and shows Chiffres au with the oldest date`.
  - `figures never wrap and use narrow no-break spaces`.
  - `cta shows availability as text, not a badge`.
  - `unknown block type is skipped`.
  - `javascript href stored in db is neutralised at render` : lien rendu sans `href`.
  - `home falls back to static hero when API is down`.
  - `offre shows unavailable message when API is down`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter** d'après `Signature.dc.html` (espacements, grilles, section « preuve » à 96 px de padding vertical sur ordinateur). Les liens de bloc passent par `safeLinkUrl`.
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(web): blocs publics, accueil, offre et à propos`.

### Task 12 : Réalisations publiques

**Files :**
- Create : `web/src/features/portfolio/{getCaseStudies.ts, getCaseStudy.ts, CaseStudyCard.tsx}`, `web/src/app/(site)/realisations/{page.tsx, [slug]/page.tsx}` and their CSS
- Test : `web/src/features/portfolio/*.test.tsx`, `web/src/app/(site)/realisations/pages.test.tsx`

**Interfaces :**
- Consumes : Task 9, `BlockList` and `formatFigure` (Task 11), `Markdown`.
- Produces :
  - `/realisations` : the blocks of the `realisations` page (intro), then the cards of the visible case studies. A card shows title, client, period, summary and stack, and links to the detail page. With no case study : « Les études de cas arrivent bientôt. ».
  - `/realisations/[slug]` :
    - `h1` title ;
    - the line `client · période · rôle` ;
    - cover ;
    - figures `dl`, with « Chiffres au … » and the source links ;
    - Markdown `body` ;
    - stack as a list ;
    - links ;
    - `permanentRedirect` from a former slug ;
    - `notFound()` if absent ;
    - 503 page if the API is down ;
    - `generateMetadata` (`seoTitle ?? title`, `description`).

- [ ] **Step 1 : tests qui échouent.**
  - `list renders intro blocks then cards`.
  - `empty list shows the coming soon message`.
  - `detail redirects permanently from former slug`.
  - `detail 404 for missing`.
  - `figure source links open safely` (`rel="noopener noreferrer"`).
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(web): pages réalisations`.

### Task 13 : Admin — éditeur de blocs et révision des pages

**Files :**
- Create :
  - `web/src/app/admin/(protected)/pages/{page.tsx, [key]/page.tsx, [key]/revision/page.tsx}` ;
  - `web/src/features/pages-admin/{PageSeoForm.tsx, BlockEditor.tsx, blockForms/*.tsx, blockFormData.ts, actions.ts, diffBlocks.ts, BlocksDiff.tsx, blockLabels.ts}`.
- Modify :
  - `web/src/app/admin/(protected)/AdminNav.tsx` : « Pages », « Réalisations » and « Avis » are added ;
  - `web/src/features/articles/{diffContent.ts, RevisionDiff.tsx, RevisionDecision.tsx}`, generalised to take a list of field descriptors (`{key, label, kind: "text" | "markdown"}`) instead of the article fields alone.
- Test : `web/src/features/pages-admin/*.test.ts(x)`

**Interfaces :**
- Consumes : Task 8, `requireSession`, `RevisionDecision`.
- Produces :
  - `/admin/pages` : the 4 pages, with « Révision en attente » where there is one.
  - `/admin/pages/[key]` :
    - **SEO form :** « Titre de référencement (optionnel) », « Description ».
    - **Block list :** one `<details>` per block, with the summary « {n}. {libellé du type} — {titre} ». Each block has its form and the buttons « Monter », « Descendre » and « Supprimer le bloc ».
    - **Adding a block :** a « Type de bloc » `select` and the « Ajouter un bloc » button.
    - **Each button** is a Server Action. It rebuilds the full `blocks` list and calls `PUT` with `version`, then reports « Page enregistrée. », the revision message from Plan 2, or the 409 and 403 messages.
  - Item lists (`steps.items`, `faq.items`, etc.) : fieldsets numbered by index, plus an empty trailing fieldset to add one. An item whose fields are all empty is dropped by `blockFormData`. No drag and drop.
  - Field labels come from `blockLabels.ts`, one stable label per field. Example: « Titre », « Texte », « Libellé du bouton », « Lien du bouton », « Étude de cas » (a `select` of every case study, all statuses).
  - `diffBlocks(live: Block[], revision: Block[]): BlockChange[]`, where `BlockChange = {id, type, index, kind: "added" | "removed" | "moved" | "changed" | "unchanged", fields?: FieldDiff[]}`, matched by `id`. A block both moved and changed is reported as `changed` with `from`/`to` index.
  - `/admin/pages/[key]/revision` :
    - SEO changes, then block changes (added, removed, moved, changed), each with an `ins`/`del` diff announced to screen readers ;
    - unchanged blocks collapsed ;
    - « Valider la révision » and « Rejeter la révision » for Jean, read-only for the agent.

- [ ] **Step 1 : tests qui échouent.**
  - `blockFormData drops empty items and keeps order`.
  - `move up swaps with previous and keeps ids`.
  - `diffBlocks detects added, removed, moved and changed`.
  - `revision page is read-only for agent`.
  - `revision_saved outcome shows the revision message`.
  - `409 shows reload message`.
  - `every field has a visible label` (agent-friendliness, §6.4).
  - `article revision diff still passes`, after the generalisation of `diffContent`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.** Même conception de formulaire qu'`ArticleForm` : `method="post"`, bouton désactivé avant l'hydratation, `aria-invalid`, `aria-describedby`, messages en `role="status"` ou `role="alert"`. Les violations `blocks[i]…` s'affichent sous le champ correspondant.
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(admin): éditeur de blocs et révisions des pages`.

### Task 14 : Admin — études de cas

**Files :**
- Create : `web/src/app/admin/(protected)/realisations/{page.tsx, nouveau/page.tsx, [id]/page.tsx, [id]/revision/page.tsx}`, `web/src/features/portfolio-admin/{CaseStudyForm.tsx, FiguresField.tsx, actions.ts, fields.ts}`
- Modify : `web/src/features/articles/ArticleActions.tsx`, generalised to `PublicationActions` with a `resource: "articles" | "case-studies"` prop. The articles keep exactly the same behaviour.
- Test : `web/src/features/portfolio-admin/*.test.tsx`, `web/src/features/articles/ArticleActions.test.tsx`

**Interfaces :**
- Consumes : Task 8, `PublicationActions`, `CoverField`, `MarkdownField`, the generalised `RevisionDiff`.
- Produces :
  - List with status filter and « Nouvelle étude de cas ».
  - Form fields : « Titre », « Titre de référencement (optionnel) », « Slug », « Description », « Client », « Période », « Rôle », « Résumé », « Contenu (Markdown) », « Stack (une technologie par ligne) », « Image de couverture », « Texte alternatif », « Liens », « Date de publication ».
  - **`FiguresField` :** one fieldset per figure, with « Valeur », « Unité », « Valeur approchée », « Libellé », « Date du chiffre » and « Source (https) », plus an empty fieldset to add one. A decimal comma is accepted in « Valeur ».
  - **Revision page :** same rendering as the articles, with the case study descriptors.

- [ ] **Step 1 : tests qui échouent.**
  - `figure value accepts decimal comma`.
  - `agent does not see Publier when setting is off`.
  - `article actions unchanged after generalisation`.
  - `stack textarea maps to list`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(admin): études de cas`.

### Task 15 : Admin — avis

**Files :**
- Create : `web/src/app/admin/(protected)/avis/{page.tsx, nouveau/page.tsx, [id]/page.tsx}`, `web/src/features/reviews-admin/{ReviewForm.tsx, SelectionToggle.tsx, actions.ts}`
- Test : `web/src/features/reviews-admin/*.test.tsx`

**Interfaces :**
- Consumes : Task 6.
- Produces :
  - **List :** each review shows its text (truncated to 160 characters), author, source and state « Affiché » or « Masqué », and a link to edit it. « Afficher sur le site » is shown to Jean only ; « Retirer du site » is shown to both roles. Selection is immediate, and its message is « Avis affiché sur le site. » or « Avis retiré du site. ».
  - **Form :** « Texte », « Auteur », « Rôle de l'auteur », « Source » (`select` : Malt, Codeur, LinkedIn), « Lien vers l'avis (https) » (required), « Note (1 à 5) » and « Date de réception ». A link from another platform shows the API message « Le lien doit mener à l'avis sur {Malt|Codeur|LinkedIn}. » under the field.
  - « Supprimer » is shown to Jean only. If the agent edits a displayed review, the API answers 403 and the page shows « Action réservée au compte de Jean. ».

- [ ] **Step 1 : tests qui échouent.**
  - `toggle shows immediate message`.
  - `select button hidden from agent, remove button shown`.
  - `source lists only Malt, Codeur and LinkedIn; link is required`.
  - `agent editing displayed review sees owner-only message`.
  - `delete hidden from agent`.
- [ ] **Step 2 : lancer** `pnpm test`. Attendu : FAIL.
- [ ] **Step 3 : implémenter.**
- [ ] **Step 4 : lancer** `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `feat(admin): avis clients`.

### Task 16 : Bout en bout, Lighthouse, seed et documentation

**Files :**
- Create : `api/src/Pages/Infrastructure/Console/SeedPagesE2eCommand.php`, `web/e2e/{pages.spec.ts, portfolio.spec.ts, reviews.spec.ts}`
- Modify : `web/e2e/layout.spec.ts`, `web/lighthouserc.json`, `compose.e2e.yaml` (appel du seed), `README.md`

**Interfaces :**
- Consumes : tout ce qui précède.
- Produces :
  - **The e2e seed** reproduces the validated mockup on `accueil` :
    - hero ;
    - steps « Plus de code, sans perdre la main sur la prod » ;
    - highlight of a published case study « archilan.fr », with 4 figures and a checklist ;
    - steps « Comment on travaille » ;
    - references ;
    - reviews ;
    - cta.

    It also creates 2 reviews, one of them displayed, each with a source (Malt, Codeur or LinkedIn) and a link to the original review on that platform. Texts come from the spec and the mockup, with **no** forbidden word and no price.
  - **README :** section « Piloter les pages avec un agent ». It covers the block JSON format with one example per type, `PUT /api/admin/pages/{key}` with `version`, the rule « toute modification de l'agent est une révision », reviews (verifiable sources only, the agent prepares and can withdraw, Jean alone displays), and the restriction on Markdown images.

- [ ] **Step 1 : specs Playwright** (projets `mobile` et `desktop`, sélecteurs par libellés accessibles) :
  - `agent edits a home block and moves it; public home is unchanged until owner approves` ;
  - `owner edits a page block directly and it appears on /` ;
  - `agent publishes nothing: case study stays out of /realisations until owner publishes` ;
  - `case study appears in the home highlight once published` ;
  - `owner selects a review and it appears on / immediately; agent cannot select` ;
  - `external image in a rich text block is refused with the French message` ;
  - `layout.spec` : add `/`, `/offre`, `/a-propos`, `/realisations`, a case study, `/admin/pages/accueil` ; light and dark ; at 390 × 664 the « Parlons de votre équipe » button of the seed is visible without scrolling.
- [ ] **Step 2 : Lighthouse** (émulation mobile) sur `/`, `/offre`, `/articles` et un article. Les seuils restent inchangés et ne peuvent que monter.
- [ ] **Step 3 : README.**
- [ ] **Step 4 : lancer** la stack e2e, puis `pnpm e2e` et `pnpm lhci`, ainsi que `composer qa` et `pnpm qa`. Attendu : PASS.
- [ ] **Step 5 : commit** `test: e2e des pages en blocs, réalisations et avis`.

---

## Couverture de la spec par ce plan

| Spec | Couvert ici | Plan |
|---|---|---|
| §6.1 Accueil (accroche, badge, preuve, références, avis, appel à l'action, mention agents IA) | Tasks 10, 11, 16 | 3 |
| §6.1 Offre, À propos | Task 11 (textes saisis par Jean ou l'agent) | 3 |
| §6.1 Réalisations, liste et détail | Tasks 5, 9, 12 | 3 |
| §6.1 Contact, mentions légales | — | 4 |
| §6.2 Disponibilité en en-tête, sur l'accueil et dans l'appel à l'action ; doublon et zone vide corrigés | Tasks 10, 11 | 3 |
| §6.3 Études de cas (états, SEO) | Tasks 5, 7, 8, 14 | 3 |
| §6.3 Pages fixes en blocs typés, SEO des pages | Tasks 4, 7, 8, 11, 13 | 3 (Contact : 4) |
| §6.3 Avis : texte, auteur, source vérifiable (Malt, Codeur, LinkedIn) avec lien, sélection par Jean | Tasks 6, 15 | 3 |
| §6.4 Révisions pour études de cas et pages fixes | Tasks 1, 4, 5, 8, 13, 14, 16 | 3 |
| §6.4 Actions immédiates : sélection des avis (Jean seul ; l'agent peut retirer) | Tasks 6, 15, 16 | 3 |
| §5 Mobile first, 44 px, Lighthouse mobile | Tasks 10–16 | 3 |
| §9 Identité visuelle claire et sombre, validée par Jean | Tasks 10, 11 | 3 |
| Décision de Jean : images du Markdown limitées au site | Task 3 | 3 |
| P22 : 24 mégapixels, mémoire bornée | Task 2 | 3 |
| Reports du plan 1 (badge en double, zone vide, badge au-dessus de l'admin) | Task 10 | 3 |
| §6.5 Open Graph, JSON-LD, sitemap ; rendu statique des pages SEO | — | 5 |
