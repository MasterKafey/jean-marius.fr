# Refonte visuelle du site public — conception

Date : 2026-12-13. Validée par Jean (direction, option 2, photo en signature).

## 1. Intention

Après la mise en production, Jean trouve le rendu « pas terrible » : sections bizarres, couleurs qui semblent « plantées ». Il veut un site au contenu simple et professionnel, avec le bleu marine et le violet d'archilan.fr qu'il aime, **sans que ça fasse « site généré par IA »** (c'est un anti-objectif explicite : son métier est d'encadrer les agents, un site au look généré dit l'inverse).

Diagnostic retenu :

- Les couleurs ne sont pas cassées dans le code. Le malaise vient de surfaces gris-bleu (`#111A2B`, `#22304A`) qui ne s'accordent pas avec un violet pastel, de trois bleus nuit presque identiques d'une section à l'autre, de bordures sans logique, d'un mode clair où l'on passe d'une bande blanche vide à un bandeau violet plein.
- Le site coche les marqueurs du « look IA » relevés par les sources (blogs de praticiens, billet d'Anthropic sur la convergence des modèles) : Inter et Space Grotesk, violet/indigo comme couleur principale, structure accroche → trois cartes → appel à l'action, cartes arrondies partout (pastille « Disponible », coches vertes, tuiles), aucune vraie image.
- Le conteneur (1120 px) laisse de grandes marges vides sur grand écran.

Référence visuelle validée : la maquette `sans-ia-v3c` (compagnon visuel, `.superpowers/brainstorm/…/content/sans-ia-v3c.html`, non versionnée), avec la photo en **rond en signature** (variante 2 de `photo-placement.html`) au lieu du carré de la v3c.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

- Un système visuel unique pour toutes les pages publiques : un seul fond, des filets fins, pas de cartes, une hiérarchie typographique nette.
- Mettre en valeur la preuve (chiffres d'archilan.fr) avec un nouveau bloc **Chiffres clés**, éditable dans l'admin.
- Une vraie présence humaine : la photo de Jean en petit rond au-dessus du titre de l'accueil.
- Un contenu qui exploite la largeur des grands écrans.

Non-objectifs :

- L'admin (`/admin`) : elle garde son style actuel (hors `.site-shell`). Elle doit seulement continuer à fonctionner, et proposer le nouveau bloc.
- Réécrire les textes : le contenu validé par Jean ne change pas, sauf la restructuration de l'accueil décrite au §6.
- Le mode clair : il est supprimé (voir §4).

Anti-objectifs (échec même si « ça marche ») :

- Tout retour des marqueurs IA : Inter, Space Grotesk, dégradés, violet en fond de bouton ou de bandeau, cartes à coches, tuiles de chiffres en grille de cartes, pastilles arrondies, icônes décoratives, fausse console.
- Une régression d'accessibilité ou de performance (Lighthouse mobile, zones tactiles, contrastes).
- Une page dont Jean perd la main depuis l'admin (pas de page codée en dur).

## 3. Approches envisagées

1. **Restylage seul** (CSS et composants, schéma inchangé). Limite : les chiffres restent une liste à puces dans un bloc de texte.
2. **Restylage + bloc « Chiffres clés »** (API, admin, front). **Choisie par Jean** : c'est la seule qui met la preuve en valeur tout en restant éditable.
3. **Accueil codé en dur.** Écartée : Jean perdrait la main depuis l'admin.

## 4. Système visuel (décisions de Jean et de Claude)

### Thème

- **Sombre uniquement** (décision de Claude, annoncée à Jean, non contestée) : on retire `@media (prefers-color-scheme: dark)` et les valeurs claires de `web/src/styles/tokens.css` ; `html:has(.site-shell)` passe en `color-scheme: dark`.
- Le site public n'a plus qu'un fond. Aucune section n'a de fond propre ; elles sont séparées par un filet `1px var(--line)` et de l'espace.

### Jetons de couleur (remplacent ceux du plan 3)

| jeton | valeur | usage |
|---|---|---|
| `--bg` | `#0D1526` | fond unique |
| `--raise` | `#121C31` | rares zones en relief (champs du formulaire, bloc de code) |
| `--line` | `#243250` | filets, bordures |
| `--text` | `#E6E9EF` | titres, texte fort, fond des boutons principaux |
| `--body` | `#B3BCCC` | texte courant |
| `--muted` | `#7D889C` | libellés, légendes, métadonnées |
| `--accent` | `#A79AF0` | violet : liens, sur-titres, soulignement du lien actif. **Jamais en fond.** |
| `--focus` | `#A79AF0` | contour de focus |
| `--on-text` | `#0D1526` | texte des boutons principaux (sur `--text`) |
| `--ok` | `#4CC79A` | point « Disponible » |
| `--warn` | `#F2A541` | états d'alerte existants |

Les jetons actuels encore référencés (`--surface`, `--panel*`, `--band*`, `--neutral*`, `--ok-bg`…) sont soit supprimés avec leurs usages, soit ramenés à ces valeurs : au builder de choisir, tant qu'aucune page publique ne garde un fond de section distinct. Contraste AA (4,5:1 pour le texte, 3:1 pour les grands titres et les composants) à vérifier pour chaque couple utilisé.

### Typographie

- **IBM Plex Sans** 400/500/600 pour titres et texte ; **IBM Plex Mono** 400/500 pour sur-titres, numéros de liste, valeurs des chiffres clés, légendes de source. Via `next/font/google`, sous-ensemble `latin`, `display: swap`, variables `--font-text` et `--font-mono` (on supprime `--font-display` ou on le fait pointer sur Plex Sans).
- Échelle (desktop, ramenée proportionnellement sur mobile avec `clamp`) : h1 ≈ 54 px / interligne 1,06 ; h2 ≈ 34 px / 1,15 ; texte 17 px / 1,65 ; chapô 19 px ; libellés 13–14 px. Le builder fixe les valeurs `clamp` exactes ; il évite l'échelle Tailwind par défaut (12/14/16/18/24/30/36/48/60).
- Titres en graisse 600, `letter-spacing: -0.015em`. Longueur de ligne des paragraphes limitée (~60 caractères).

### Mise en page

- Conteneur : `max-width: 1520px`, marges latérales `clamp(20px, 4vw, 56px)`. Les textes longs restent limités en largeur, les grilles occupent toute la largeur.
- Espacement vertical entre sections : environ 80 px desktop, 56 px mobile.
- Rayons : 2 px partout (boutons, images). Aucune ombre.
- Mobile first ; à 360 px tout passe en une colonne, sans défilement horizontal.

### Composants

- **Bouton principal** : fond `--text`, texte `--on-text`, rayon 2 px. **Secondaire** : lien texte violet souligné (plus de bouton à bordure). Zones tactiles ≥ 44 × 44 px conservées.
- **Sur-titre** : Plex Mono 13 px, `--accent`, casse normale (pas de capitales espacées).
- **Navigation** : nom en Plex Sans 600, liens en `--body`, « Contact » distingué par un soulignement violet (plus de bouton plein). La pastille « Disponible » de l'en-tête disparaît (la disponibilité passe dans la signature de l'accroche et dans l'appel à l'action).
- **Pied de page** : inchangé dans son contenu, restylé (filet, `--muted`).

## 5. Blocs

Chaque bloc existant garde son schéma (sauf mention) ; seul le rendu change.

| bloc | nouveau rendu |
|---|---|
| `hero` | Si `portrait` est renseigné : **signature** au-dessus du titre — portrait rond 44–48 px, « Jean Marius » en 600, puis la `bio` sur une ligne en `--muted`, puis un point vert « Disponible » si le réglage de disponibilité le dit (même source que l'appel à l'action). Le portrait n'est plus affiché en 64 px sous les boutons. Sans portrait ni bio : pas de signature. Titre aligné à gauche, chapô, bouton principal + lien secondaire. |
| `checklist` | Liste de lignes séparées par des filets, numérotées `01`, `02`… en Plex Mono `--muted`. Plus de coches, plus de cadre. Sur desktop, titre à gauche (5/12) et liste à droite (7/12). |
| `steps` | Même langage que la checklist : numéros en mono, titre et texte, filets. Plus de cartes. |
| `rich_text` | Prose sur fond nu, largeur de lecture limitée, liens violets soulignés. |
| `case_study_highlight` | Deux colonnes desktop : texte (sur-titre, titre, intro, chiffres de l'étude s'il y en a, lien « Lire l'étude de cas ») et **image de couverture de l'étude de cas** à côté. Si la charge utile de la page n'expose pas la couverture, l'API l'ajoute (même format que la liste des réalisations). Sans couverture : une colonne. |
| `faq` | Questions séparées par des filets, sans cadre. |
| `cta` | Plus de bandeau coloré : filet au-dessus, titre h2, texte, bouton principal, et « Disponible » en texte simple avec point vert si `showAvailability`. |
| `references`, `reviews` | Même langage : filets, pas de cartes, citation en Plex Sans italique ou en `--body`. |
| **`key_figures` (nouveau)** | Voir ci-dessous. |

Pages hors blocs (liste et détail des articles, réalisations, étude de cas, contact avec son formulaire, mentions légales, 404) : même système (fond unique, filets, typo, conteneur). La grille des réalisations et des articles : vignettes sans cadre, image puis texte.

### Nouveau bloc `key_figures` (« Chiffres clés »)

Champs (mêmes règles de nettoyage et messages d'erreur que les autres blocs) :

- `eyebrow` : texte ≤ 40, optionnel.
- `title` : texte ≤ 120, optionnel.
- `items` : 2 à 6 éléments (message existant « {n} éléments maximum. », et un message de minimum cohérent avec « Au moins un élément. », voir §8), chacun :
  - `value` : nombre, obligatoire, mêmes bornes que `Portfolio\Domain\Figure` (valeur absolue ≤ 10¹², 2 décimales max) ;
  - `unit` : texte ≤ 8, optionnel ;
  - `label` : texte ≤ 80, obligatoire ;
  - `approximate` : booléen.
- `footnote` : texte ≤ 200, optionnel (ex. « Mesuré sur les dépôts au 22 novembre 2026… »). Pas de Markdown.

Rendu : rangée de 2 à 4 colonnes (2 sur mobile) au-dessus d'un filet ; valeur en Plex Mono 500 ≈ 34 px, `tabular-nums`, `white-space: nowrap`, formatée par `formatFigure` existant ; libellé dessous en `--muted` ; note en mono `--muted`. Réutiliser le composant `Figures` existant (ou l'étendre) plutôt qu'en créer un second.

Bout en bout : domaine Pages (nouvelle classe de bloc + `BlockType`), validation, sérialisation API et contrat OpenAPI, révisions et diff de l'admin (`diffBlocks`, `blockLabels`), formulaire d'édition (`blockForms/KeyFiguresForm`, champs indexés `blocks.<i>.items.<n>.value` etc., analysés par `blockFormData`), rendu public, données de test e2e. Le libellé dans le sélecteur de type : « Chiffres clés ». Deptrac : le domaine Pages ne dépend pas de Portfolio ; dupliquer la petite validation du nombre ou la remonter dans `Shared` (au builder).

## 6. Contenu après déploiement (opérations, pas du code)

Après la mise en production de la refonte, par l'agent via l'admin (révision que Jean valide), avec Jean qui connecte l'agent :

1. Accueil : remplacer la liste à puces du bloc « La preuve : archilan.fr » par un bloc `key_figures` (290 000 lignes applicatives, 97 000 lignes de test, 1 173 pull requests mergées, 124 releases ; note « Mesuré sur les dépôts au 22 novembre 2026, six mois et demi après le premier commit. PHPStan au niveau maximum du premier au dernier. ») suivi du texte restant.
2. Accueil : renseigner le portrait de l'accroche avec la photo de profil de Jean (récupérée de l'ancien WordPress, `wp-content/uploads/2024/12/0jc9g6zzmtbby1caaaoidkr3aar1.jpg`, 500 × 500) et une bio courte « Architecte et techlead · Clermont-Ferrand ».

Rien de ce contenu n'est versionné dans le dépôt public (hors données de test e2e génériques).

## 7. Contraintes

- Toutes les contraintes des plans précédents s'appliquent (versions, Deptrac, Conventional Commits, mots interdits dans les textes livrés par le code, rendu Markdown sans HTML brut, liens saisis validés, 44 px, focus visible).
- Le contrat de focus du plan 3 reste : `:focus-visible { outline: 3px solid var(--focus); outline-offset: 3px }`.
- Lighthouse mobile : pas de régression par rapport à aujourd'hui sur l'accueil (performance, accessibilité, SEO).
- Captures de non-régression (tests e2e visuels ou Playwright existants) mises à jour : 360 px et desktop, **sombre uniquement**.
- Dépôt public : aucune donnée commerciale, aucune photo de Jean dans le dépôt (le portrait vit dans la médiathèque de production).

## 8. Précisions (décisions de Claude après relecture)

- **Disponibilité dans l'accroche :** le point « Disponible » n'apparaît que dans la signature, donc seulement sur une accroche qui a un portrait. Pas de nouveau champ dans le bloc `hero`. Donnée : la même lecture de disponibilité que celle qui alimente aujourd'hui la pastille de l'en-tête (`getAvailability`) ; cette lecture quitte l'en-tête et sert la signature et l'appel à l'action, donc pas d'appel API supplémentaire par page. `AvailabilityBadge` est réutilisé ou remplacé par un rendu texte + point, au builder ; les tests de `SiteHeader` sont mis à jour.
- **Couverture de l'étude de cas :** `PublicHighlightedCaseStudySchema` gagne un champ `cover` nullable qui reprend `PublicCaseStudyCoverSchema` (déjà utilisé par la liste publique). La résolution passe par ce que `PageReferences` fait déjà pour l'étude de cas ; si Deptrac l'interdit, le builder choisit l'adaptateur le plus étroit, sans que le domaine Pages dépende de Portfolio.
- **`key_figures` :** 2 à 6 éléments. Nouveau type, donc aucune donnée existante ni migration de données (le type est stocké comme chaîne dans le JSON des blocs) ; si le stockage impose une liste de types côté base, l'ajouter.
- **Chiffres d'une étude de cas** (dans `case_study_highlight` et la page de l'étude) : même rendu que `key_figures`, via le même composant `Figures` étendu (une seule variante visuelle).
- **Admin :** elle reste exactement comme aujourd'hui (claire). Les nouveaux jetons et le thème sombre unique s'appliquent au site public ; si `tokens.css` est partagé, le builder les limite à `.site-shell` ou garde les valeurs dont l'admin a besoin.
- **Vérification :** il n'existe pas de tests de captures d'écran dans le dépôt ; on n'en ajoute pas. Les tests e2e fonctionnels existants sont adaptés. Lighthouse tourne déjà en CI : ses seuils actuels doivent continuer à passer. Une passe visuelle manuelle (360 px et 1440/1920 px) est faite avant la PR, captures à l'appui dans la PR.

## 9. Laissé au builder

- Valeurs `clamp` exactes de l'échelle et des espacements.
- Découpage des tâches et ordre (le bloc `key_figures` de bout en bout peut précéder ou suivre le restylage).
- Sort des jetons obsolètes (suppression ou alias), tant que le §4 est respecté.

