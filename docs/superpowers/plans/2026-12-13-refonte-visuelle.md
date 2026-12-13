# Refonte visuelle du site public — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Donner au site public un système visuel sobre et professionnel (sombre, IBM Plex, filets, sans marqueurs « site généré ») et ajouter un bloc de page « Chiffres clés » éditable de bout en bout.

**Architecture:** Côté API (Symfony, DDD), un nouveau bloc `key_figures` dans le module Pages, dont la validation du nombre est remontée dans `Shared` pour la partager avec `Portfolio\Domain\Figure` ; l'étude de cas mise en avant expose sa couverture. Côté front (Next.js), nouveaux jetons et polices limités au site public, rendu de chaque bloc refait en CSS Modules, formulaire d'admin du nouveau bloc.

**Tech Stack:** PHP 8.4 / Symfony 7.4, PHPUnit, Deptrac, Nelmio (OpenAPI) ; Next.js, TypeScript, Vitest + Testing Library, Playwright, Lighthouse CI ; `openapi-typescript` (`pnpm api:generate`).

**Spec:** `docs/superpowers/specs/2026-12-13-refonte-visuelle-design.md` — elle fait autorité ; lire §4, §5 et §8 avant toute tâche front.

## Global Constraints

- Toutes les contraintes des plans 1 à 6 restent : Deptrac (un module ne dépend que de lui-même et de `Shared`), Conventional Commits en minuscules, lignes ≤ 100 caractères, trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`, rendu Markdown sans HTML brut, liens saisis validés, mots interdits dans les textes livrés par le code (« développeur PHP », « Symfony », « full stack », « X ans d'expérience »).
- Dépôt public : aucune donnée commerciale, aucune photo de Jean, aucun contenu réel de production dans le code (seed e2e générique seulement).
- Jetons (site public uniquement, sombre uniquement) : `--bg #0D1526`, `--raise #121C31`, `--line #243250`, `--text #E6E9EF`, `--body #B3BCCC`, `--muted #7D889C`, `--accent #A79AF0`, `--focus #A79AF0`, `--on-text #0D1526`, `--ok #4CC79A`, `--warn #F2A541`. Le violet n'est **jamais** un fond.
- Polices : IBM Plex Sans 400/500/600 (`--font-text`), IBM Plex Mono 400/500 (`--font-mono`), via `next/font/google`, `subsets: ["latin"]`, `display: "swap"`. Plus aucune référence à Inter, Space Grotesk ou JetBrains Mono.
- Conteneur : `max-width: 1520px`, `padding-inline: clamp(20px, 4vw, 56px)` ; rayons 2 px ; aucune ombre, aucun dégradé ; sections séparées par `1px solid var(--line)`, sans fond propre.
- Focus : `:focus-visible { outline: 3px solid var(--focus); outline-offset: 3px }`. Zones tactiles ≥ 44 × 44 px.
- L'admin (`/admin`) garde exactement son apparence actuelle.
- Chiffres : `formatFigure` existant, `font-variant-numeric: tabular-nums`, `white-space: nowrap`.
- Lighthouse CI (`web/lighthouserc.json`) : performance ≥ 0,9, accessibilité, bonnes pratiques et SEO ≥ 0,95, inchangés.

## Review Focus

1. Une valeur non numérique saisie dans « Chiffres clés » (« beaucoup », « 1,2,3 ») doit donner une erreur 422 sur le champ `value` de l'élément, pas une erreur 500 ni une valeur 0 silencieuse — test en Task 2 (API) et Task 4 (lecture du formulaire).
2. L'API de disponibilité ne répond pas alors que l'accroche a un portrait : la page s'affiche, la signature aussi, sans le point « Disponible » — test en Task 6.
3. Étude de cas mise en avant sans couverture : une seule colonne, aucune balise `img` vide — test en Task 6 (et `cover: null` en Task 3).
4. Six chiffres clés avec une unité de 8 caractères sur un écran de 360 px : pas de défilement horizontal — vérifié en Task 7 (e2e, largeur du document ≤ largeur de la fenêtre).
5. Les valeurs « 86,84 », « -0,5 », « 1 000 » saisies dans l'admin arrivent à l'API comme nombres (86.84, -0.5, 1000) et s'affichent « 86,84 », « -0,5 », « 1 000 » — test en Task 4.

---

### Task 1: Validation du nombre partagée (`Shared`)

**Files:**
- Create: `api/src/Shared/Domain/Validation/FigureNumber.php`
- Modify: `api/src/Portfolio/Domain/Figure.php` (délègue `normalized`, `checkValue`, `hasAtMostTwoDecimals`)
- Modify: `api/src/Shared/Domain/Validation/Violations.php` (`count()` : message pour `min > 1`)
- Test: `api/tests/Unit/Shared/FigureNumberTest.php`, `api/tests/Unit/Shared/ViolationsTest.php` (créer s'il n'existe pas)

**Interfaces:**
- Produces: `FigureNumber::VALUE_MAX = 1e12` ; constantes de message `INVALID_VALUE`, `VALUE_TOO_LARGE`, `TOO_MANY_DECIMALS` (valeurs exactes reprises de `Figure`) ; `FigureNumber::normalize(int|float|null $value): int|float|null` ; `FigureNumber::check(Violations $violations, string $field, int|float|null $value): void`. `Figure` garde ses constantes publiques en alias (`Figure::VALUE_MAX = FigureNumber::VALUE_MAX`, etc.) pour ne rien casser.
- Produces: `Violations::count()` émet `« Au moins {min} éléments. »` quand `$count < $min` et `$min > 1` ; `Violations::AT_LEAST_ONE` inchangé pour `$min = 1`.

- [ ] **Step 1: tests qui échouent.** `FigureNumberTest` : `normalize(12.0) === 12` ; `normalize(1.5) === 1.5` ; `check` sur `null` → `Violations::REQUIRED` ; sur `INF` → `INVALID_VALUE` ; sur `1e12 + 1` → `VALUE_TOO_LARGE` ; sur `1.234` → `TOO_MANY_DECIMALS` ; sur `86.84`, `-0.5`, `0` → aucune violation. `ViolationsTest` : `count('f', 1, 2, 6)` → message « Au moins 2 éléments. » ; `count('f', 0, 1, 6)` → « Au moins un élément. ».
- [ ] **Step 2:** `docker compose exec api vendor/bin/phpunit tests/Unit/Shared` → FAIL (classe absente).
- [ ] **Step 3:** implémenter `FigureNumber` en déplaçant la logique de `Figure` (même algorithme textuel `sprintf('%.2F')`) ; `Figure` l'appelle.
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit` puis `vendor/bin/deptrac` et `vendor/bin/phpstan` → tout vert (les tests `Portfolio` existants passent sans modification).
- [ ] **Step 5:** commit `refactor(api): validation du nombre d'un chiffre clé partagée`.

### Task 2: Bloc `key_figures` dans l'API

**Files:**
- Create: `api/src/Pages/Domain/Block/KeyFigures.php`
- Modify: `api/src/Pages/Domain/Block/BlockType.php` (`case KeyFigures = 'key_figures';`), `api/src/Pages/Domain/Block/Block.php` (branche du `match`)
- Create: `api/src/Pages/Infrastructure/Http/Admin/Schema/Block/KeyFiguresBlockSchema.php`, `.../Block/KeyFigureItemSchema.php`
- Modify: `PageContentViewSchema.php`, `PageContentChangesSchema.php` (oneOf `KeyFiguresBlock`), `api/src/Pages/Infrastructure/Http/PublicApi/Schema/PublicBlockSchema.php` (discriminateur `'key_figures' => '#/components/schemas/KeyFiguresBlock'` + oneOf)
- Modify: `api/openapi.json` (régénéré), `web/src/lib/api/schema.d.ts` (`pnpm api:generate`)
- Modify: `api/src/Pages/Infrastructure/Console/SeedPagesE2eCommand.php` (un bloc `key_figures` générique sur l'accueil, après le premier `steps`, 4 éléments dont un `approximate` et un avec unité `%`, note générique)
- Test: `api/tests/Unit/Pages/BlocksTest.php`, `api/tests/Api/Pages/AdminPagesTest.php`, `api/tests/Api/Pages/PublicPagesTest.php`

**Interfaces:**
- Consumes: `FigureNumber` (Task 1).
- Produces: forme JSON du bloc, identique en admin et en public :
  `{id, type: "key_figures", eyebrow: ?string ≤40, title: ?string ≤120, items: list<{value: int|float, unit: ?string ≤8, label: string ≤80, approximate: bool}> (2..6), footnote: ?string ≤200}`.
  Constantes `KeyFigures::EYEBROW_MAX = 40`, `TITLE_MAX = 120`, `ITEMS_MIN = 2`, `ITEMS_MAX = 6`, `UNIT_MAX = 8`, `LABEL_MAX = 80`, `FOOTNOTE_MAX = 200`. Un élément dont `value` n'est pas un nombre JSON est lu `null` (comme `Figure::fromArray`).

- [ ] **Step 1: tests qui échouent** dans `BlocksTest` (en suivant les fournisseurs existants) : aller-retour canonique d'un `key_figures` complet dans `testEveryBlockTypeRoundTripsInCanonicalForm` ; `countLimits` : `key_figures.items` min 2 (« Au moins 2 éléments. ») max 6 (« 6 éléments maximum. ») ; `lengthLimits` : eyebrow 40, title 120, `items[0].unit` 8, `items[0].label` 80, footnote 200 ; `requiredFields` : `items[0].label` ; `optionalFields` : eyebrow, title, footnote, `items[0].unit` à null si vides ; nouveau test `testKeyFigureValueMustBeANumber` : `value: "beaucoup"` → violation `blocks[0].items[0].value` « Ce champ est obligatoire. » ; `value: 1.234` → « 2 décimales maximum. » ; `value: 12.0` → relu `12`.
- [ ] **Step 2:** `vendor/bin/phpunit tests/Unit/Pages/BlocksTest.php` → FAIL.
- [ ] **Step 3:** implémenter `KeyFigures` sur le modèle de `Checklist` (`fromData`, `fields`, `check`, `type`) ; validation de `value` par `FigureNumber::check`, normalisation par `FigureNumber::normalize`.
- [ ] **Step 4:** test API : `PublicPagesTest` — une page enregistrée avec un `key_figures` est renvoyée telle quelle par `GET` public ; `AdminPagesTest` — un `PUT`/brouillon avec `items` d'un seul élément renvoie 422 et le champ `blocks[1].items`. Lancer `vendor/bin/phpunit tests/Api/Pages` → PASS.
- [ ] **Step 5:** schémas OpenAPI (`maxLength`, `minItems: 2`, `maxItems: 6`, `value` `type: number`), régénérer `api/openapi.json` avec la commande utilisée par le job `contract` de `.github/workflows/ci.yml`, puis `cd web && pnpm api:generate` ; `pnpm tsc --noEmit` peut alors échouer sur les `switch` et tables exhaustifs du front (`BlockList.tsx`, `BlockForm.tsx`, `blockFormData.ts`, `blockLabels.ts`) : y ajouter le strict minimum provisoire pour `key_figures` (rendu `null`, lecteur et bloc vide, libellé « Chiffres clés ») — les Tasks 4 et 6 le remplacent. Seuls le typage et les tests existants doivent passer.
- [ ] **Step 6:** seed e2e mis à jour ; `vendor/bin/phpstan`, `deptrac`, suite API complète → PASS.
- [ ] **Step 7:** commit `feat(pages): bloc chiffres clés dans l'api`.

### Task 3: Couverture de l'étude de cas mise en avant

**Files:**
- Modify: `api/src/Pages/Application/PublicCaseStudySummary.php` (ajout `public ?array $cover` : `array{url: string, alt: string}|null`)
- Modify: `api/src/Portfolio/Infrastructure/PagesCaseStudyCatalog.php` (injecte `App\Shared\Application\MediaCatalog`, `cover` = `{url: publicUrl(coverMediaId), alt: coverAlt ?? ''}` ou `null`)
- Modify: `api/src/Pages/Application/PublicBlocks.php` (`'cover' => $caseStudy->cover` dans `highlight()`)
- Modify: `api/src/Pages/Infrastructure/Http/PublicApi/Schema/PublicHighlightedCaseStudySchema.php` (propriété `cover` requise, nullable, `oneOf` `PublicCaseStudyCover` | `null`) ; `api/openapi.json`, `web/src/lib/api/schema.d.ts`
- Test: `api/tests/Integration/Portfolio/PagesCaseStudyCatalogTest.php`, `api/tests/Api/Pages/PublicPagesTest.php`

**Interfaces:**
- Produces: `caseStudy.cover: {url: string, alt: string} | null` dans le bloc public `case_study_highlight`.

- [ ] **Step 1:** test d'intégration : une étude visible avec `coverMediaId` → `visibleSummary()->cover['url']` commence par `/media/` et `alt` vaut le texte saisi ; sans couverture → `null`. Test API : le `GET` public d'une page avec l'étude mise en avant contient `caseStudy.cover`.
- [ ] **Step 2:** lancer ces tests → FAIL.
- [ ] **Step 3:** implémenter. Deptrac : `Portfolio.Infrastructure` → `Shared.Application` est autorisé.
- [ ] **Step 4:** régénérer contrat et types ; tests API + `deptrac` + `phpstan` → PASS.
- [ ] **Step 5:** commit `feat(pages): couverture de l'étude de cas mise en avant`.

### Task 4: Formulaire « Chiffres clés » dans l'admin

**Files:**
- Create: `web/src/features/pages-admin/blockForms/KeyFiguresForm.tsx`
- Modify: `web/src/features/pages-admin/blockForms/BlockForm.tsx` (case `key_figures`), `blockFormData.ts` (lecteur + bloc vide), `blockLabels.ts` (type, libellés, liste), `diffBlocks.ts` si un `switch` l'exige
- Move: `parseFigureValue` de `web/src/features/portfolio-admin/fields.ts` vers `web/src/features/figures/parseFigureValue.ts` (réexport conservé dans `fields.ts` ou imports mis à jour)
- Test: `blockFormData.test.ts`, `BlockEditor.test.tsx`, `diffBlocks.test.ts`

**Interfaces:**
- Consumes: type `BlockOf<"key_figures">` généré en Task 2.
- Produces: noms de champs `blocks.<i>.eyebrow`, `.title`, `.items.<n>.value`, `.items.<n>.unit`, `.items.<n>.label`, `.items.<n>.approximate` (case à cocher, `"on"`), `.footnote`. Bloc vide : `{eyebrow: null, title: null, items: [], footnote: null}`.
- Libellés exacts : type « Chiffres clés » ; champs « Sur-titre (optionnel) », « Titre (optionnel) », « Valeur », « Unité (optionnelle) », « Libellé », « Valeur approchée », « Note (optionnelle) » ; liste `{ item: "Chiffre", add: "Nouveau chiffre" }`.

- [ ] **Step 1: tests qui échouent** (`blockFormData.test.ts`) : `items.0.value = "86,84"` → `86.84` ; `"-0,5"` → `-0.5` ; `"1 000"` → `1000` ; `"beaucoup"` → transmis tel quel (chaîne) pour que l'API réponde 422 ; un élément entièrement vide (valeur, unité, libellé vides, case décochée) est retiré ; `approximate: "on"` → `true`, absent → `false` ; `unit` vide → `null`. `BlockEditor.test.tsx` : « Chiffres clés » apparaît dans le sélecteur de type et l'ajout affiche le bouton « Nouveau chiffre ». `diffBlocks.test.ts` : changer la valeur d'un chiffre est signalé sous le libellé « Valeur ».
- [ ] **Step 2:** `cd web && pnpm vitest run src/features/pages-admin` → FAIL.
- [ ] **Step 3:** implémenter en suivant `StepsForm` / `ChecklistForm` et les helpers de `fields.tsx` ; la valeur est un `input` texte `inputMode="decimal"` (pas `type="number"`, pour accepter « 86,84 »).
- [ ] **Step 4:** `pnpm vitest run`, `pnpm tsc --noEmit`, `pnpm lint` → PASS.
- [ ] **Step 5:** commit `feat(admin): édition du bloc chiffres clés`.

### Task 5: Jetons, polices et coquille du site

**Files:**
- Modify: `web/src/styles/tokens.css` (jetons des Global Constraints, sans `prefers-color-scheme`), `web/src/app/globals.css` (`html:has(.site-shell) { color-scheme: dark }`, conteneur, focus, liens), `web/src/features/site/fonts.ts` (IBM Plex Sans + Mono)
- Modify: `web/src/features/site/SiteHeader.tsx` + `.module.css` (sans `AvailabilityBadge` ; « Contact » souligné en `--accent`), `MobileMenu.module.css`, `SiteFooter.module.css`, `web/src/features/pages/blocks/section.module.css` (conteneur, `.eyebrow` en Plex Mono 13 px `--accent` casse normale, `.title`, `.button` fond `--text` texte `--on-text`, `.buttonSecondary` devient lien texte souligné `--accent`, `.textLink`)
- Test: `web/src/features/site/SiteHeader.test.tsx`, `layouts.test.tsx`

**Interfaces:**
- Produces: classes partagées de `section.module.css` inchangées de nom (`inner`, `eyebrow`, `title`, `muted`, `actions`, `button`, `buttonSecondary`, `textLink`) ; nouvelles variables CSS des Global Constraints ; `--font-mono` remplace l'ancienne variable de la police mono (renommer ses usages).
- Jetons obsolètes (`--surface`, `--panel*`, `--band*`, `--neutral*`, `--ok-bg`, `--ok-text`, `--warn-bg`, `--warn-text`, `--control`, `--on-accent`, `--muted` ancien) : chaque usage dans `web/src` est remplacé par un jeton du nouveau jeu ; `grep -rn "var(--panel\|var(--band\|var(--surface" web/src` doit être vide à la fin de la Task 6. L'admin n'utilise pas ces jetons : vérifier par `grep` avant suppression, et si un usage admin existe, le laisser sur une valeur identique à l'actuelle, déclarée hors `.site-shell`.

- [ ] **Step 1:** mettre à jour `SiteHeader.test.tsx` : l'en-tête ne contient plus de texte « Disponible » ni d'appel à `getAvailability` ; le lien « Contact » a `aria-current` sur `/contact`. Lancer → FAIL.
- [ ] **Step 2:** implémenter jetons, polices, coquille, en-tête, pied de page.
- [ ] **Step 3:** `pnpm vitest run`, `pnpm tsc --noEmit`, `pnpm lint`, `pnpm build` → PASS ; `grep -rn "Inter\|Space_Grotesk\|JetBrains" web/src` → vide.
- [ ] **Step 4:** commit `style(site): jetons sombres, ibm plex et en-tête sans pastille`.

### Task 6: Rendu des blocs

**Files:**
- Create: `web/src/features/pages/blocks/KeyFigures.tsx` (+ `.module.css` si besoin)
- Modify: `web/src/features/pages/Figures.tsx` + `Figures.module.css` (rendu unique de la spec §5 : rangée 2 colonnes mobile, jusqu'à 4 desktop, valeur Plex Mono 500 ≈ 34 px, libellé `--muted` dessous, filet au-dessus)
- Modify: `web/src/features/pages/BlockList.tsx` (case `key_figures` → `<KeyFigures>` ; passe la disponibilité au `Hero`)
- Modify: `web/src/features/pages/sitePage.tsx` (`availabilityFor` : aussi quand le premier bloc est un `hero` avec `portrait`)
- Modify: `blocks/Hero.tsx` + `.module.css` (signature), `Checklist`, `Steps`, `RichText`/`Prose`, `Faq`, `CallToAction`, `References`, `Reviews`, `CaseStudyHighlight` (+ leurs `.module.css`) selon le tableau §5 de la spec
- Test: `web/src/features/pages/BlockList.test.tsx`, `fixtures.ts`, `web/src/app/(site)/pages.test.tsx`

**Interfaces:**
- Consumes: `BlockOf<"key_figures">` (Task 2), `caseStudy.cover` (Task 3), classes de `section.module.css` (Task 5).
- Produces: `Hero({ block, availability }: { block: BlockOf<"hero">; availability: string | null })` ; `KeyFigures({ block }: { block: BlockOf<"key_figures"> })` ; `Figures({ figures })` garde sa signature (`withSources` conservé).
- Signature de l'accroche : rendue seulement si `block.portrait` ; contient l'image ronde (44 × 44, `alt` du portrait), puis le nom « Jean Marius » en graisse 600 (même chaîne que l'en-tête : l'extraire dans une constante `SITE_OWNER = "Jean Marius"` de `web/src/features/site/navigation.ts`, utilisée par `SiteHeader` et `Hero`), puis la `bio` en `--muted`, puis le libellé `availability` tel que formaté par `formatAvailability`, précédé d'un point `--ok` s'il commence par « Disponible » (sinon sans point). Rien n'est affiché pour la disponibilité si `availability` est `null`.

- [ ] **Step 1: tests qui échouent** (`BlockList.test.tsx`, avec de nouvelles fixtures) : un `key_figures` rend un `dl` avec 4 `dt` et les valeurs « 290 000 », « 69 % », « ≈ 170 » (espaces U+202F) et la note ; une accroche avec portrait et `availability = "Disponible"` rend une image de 44 px dont `alt` est celui du portrait, « Jean Marius », la bio et « Disponible » ; même accroche avec `availability = null` → image et bio, pas de « Disponible » ; accroche sans portrait → aucune image ; `case_study_highlight` avec `cover` → `img` avec `src` `/media/…` et `alt` ; avec `cover: null` → aucune `img` ; `checklist` → numéros « 01 », « 02 » et plus de caractère « ✓ ». `pages.test.tsx` : `getAvailability` est appelé quand l'accroche a un portrait, pas quand aucun bloc n'en a besoin.
- [ ] **Step 2:** `pnpm vitest run src/features/pages "src/app/(site)"` → FAIL.
- [ ] **Step 3:** implémenter, CSS mobile first, selon la spec §4–§5 (deux colonnes ≥ 64rem pour `checklist`, `steps` avec titre, `case_study_highlight` avec couverture ; aucune carte, aucun fond de section).
- [ ] **Step 4:** `pnpm vitest run`, `tsc`, `lint`, `build` → PASS ; `grep -rn "var(--panel\|var(--band\|var(--surface" web/src` → vide.
- [ ] **Step 5:** commit `style(pages): rendu sobre des blocs et chiffres clés`.

### Task 7: Pages hors blocs, e2e et Lighthouse

**Files:**
- Modify: styles de `web/src/app/(site)/**` (liste et détail des articles, réalisations et page d'étude de cas, contact et `ContactForm`, mentions légales, `error`, `not-found`, `NotFoundContent`), vignettes sans cadre (image puis texte), champs du formulaire sur `--raise` avec bordure `--line`
- Modify: `web/e2e/availability.spec.ts` (la disponibilité se lit dans l'appel à l'action de l'accueil, plus dans l'en-tête), `web/e2e/layout.spec.ts`, `web/e2e/pages.spec.ts` (chiffres clés du seed visibles ; à 360 px, `document.documentElement.scrollWidth <= window.innerWidth` sur `/`, `/offre`, `/realisations`, `/articles`, `/contact`)
- Test: suites e2e ci-dessus, Lighthouse CI

- [ ] **Step 1:** mettre à jour les specs e2e (attentes ci-dessus) ; les lancer sur la stack e2e (`docker compose -f compose.yaml -f compose.e2e.yaml up -d`, seed, `pnpm playwright test`) → les nouvelles attentes échouent.
- [ ] **Step 2:** restyler les pages hors blocs.
- [ ] **Step 3:** `pnpm playwright test` → PASS ; `pnpm lhci autorun` (ou la commande du job CI) → seuils de `lighthouserc.json` tenus.
- [ ] **Step 4:** commit `style(site): pages hors blocs au nouveau système visuel`.

### Task 8: Passe visuelle et PR

- [ ] **Step 1:** sur la stack e2e, captures pleine page de `/`, `/offre`, `/a-propos`, `/realisations`, une étude de cas, `/articles`, un article, `/contact`, à 360 px et à 1440 px (outil MCP Chrome DevTools ou Playwright `page.screenshot`), rangées hors dépôt (`$CLAUDE_JOB_DIR/tmp/refonte/`).
- [ ] **Step 2:** relire chaque capture contre l'anti-objectif de la spec (§2) : aucun dégradé, aucune carte, violet jamais en fond, pas de pastille, une seule couleur de fond. Corriger et recommencer si besoin.
- [ ] **Step 3:** vérifier que `/admin` (liste des pages, éditeur d'une page, ajout d'un bloc « Chiffres clés ») a gardé son apparence.
- [ ] **Step 4:** pousser la branche et ouvrir la PR vers `main` (corps terminé par `🤖 Generated with [Claude Code](https://claude.com/claude-code)`), avec les captures jointes en commentaire ou décrites ; la fusion attend l'accord de Jean.
