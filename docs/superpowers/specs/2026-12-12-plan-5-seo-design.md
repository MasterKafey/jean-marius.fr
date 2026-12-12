# Plan 5 : référencement et reprise du WordPress — conception

Complète la spec `2026-12-10-refonte-jean-marius-fr-design.md` (§6.5 Référencement, §7 Migration). En cas de doute, la spec fait foi.

## Intention

Le nouveau site remplace jean-marius.fr. La bascule ne doit faire perdre ni le référencement acquis, ni les liens déjà partagés. Elle doit aussi rendre le site lisible par les moteurs de recherche et agréable à partager.

## Le tri des anciens articles (décidé avec Jean, 2026-12-12)

Le WordPress compte **8** articles. La spec en annonçait 9 ; la catégorie « Non classé » est vide.

| # | Ancienne URL | Destination | Nouvelle URL |
|---|---|---|---|
| 1 | `/2026/04/18/odin/` | Étude de cas | `/realisations/odin` |
| 2 | `/2026/02/23/responsabilite-technique-sans-pouvoir-decisionnel/` | Article | `/articles/responsabilite-technique-sans-pouvoir-decisionnel` |
| 3 | `/2025/03/11/archilan/` | Article, retouché par l'agent | `/articles/archilan` |
| 4 | `/2025/03/11/discord-bot-template/` | Retiré | `/articles` |
| 5 | `/2025/01/11/ma-certification-symfony/` | Retiré | `/a-propos` |
| 6 | `/2025/01/03/quest-ce-que-le-randomizer-multi-world/` | Retiré | `/articles/archilan` |
| 7 | `/2024/12/23/formation-sur-la-programmation-orientee-objet-en-python/` | Retiré | `/offre` |
| 8 | `/2024/12/18/infrastructure-devops-cle-en-main/` | Retiré | `/realisations` |

Les trois contenus repris passent par le circuit normal. L'agent les crée en brouillon depuis l'admin et téléverse leurs images dans les médias du site. Jean les relit et les publie. Aucun texte d'article n'est committé, puisque le dépôt est public et que les textes se saisissent dans l'admin.

## Objectifs

1. **Redirections 301.** Toute ancienne URL WordPress connue répond par une seule redirection 301 vers sa nouvelle adresse :
   - les 8 articles, avec ou sans barre finale ;
   - les catégories `/category/missions/`, `/category/snippets/`, `/category/evenement/` et `/category/non-classe/` ;
   - `/contact/` ;
   - les motifs génériques WordPress : `/AAAA/MM/JJ/<slug inconnu>/`, `/AAAA/MM/`, `/AAAA/`, `/page/<n>/`, `/feed/`, `/author/<x>/`, `/?p=<id>`.
2. **`sitemap.xml`.** Il est généré à partir de l'API et contient :
   - l'accueil, Offre, Réalisations, Articles, À propos, Contact et Mentions légales ;
   - chaque article publié et chaque étude de cas publiée, avec sa date de dernière modification ;
   - les catégories d'articles qui ont au moins un article publié.
3. **`robots.txt`.** Il autorise le site public, interdit `/admin` et `/api`, et indique l'adresse du sitemap.
4. **URL canoniques.** Chaque page publique déclare son URL canonique, absolue et sans barre finale.
5. **Données structurées JSON-LD :**
   - `Person` (Jean) et `ProfessionalService` (Dyosis) sur l'accueil et À propos ;
   - `BlogPosting` sur chaque article ;
   - `CreativeWork` ou `Article` sur chaque étude de cas, au choix du builder.
6. **Images de partage.** Les images Open Graph sont générées automatiquement :
   - une image par défaut pour le site ;
   - une image par article et par étude de cas, avec leur titre.

   Elles reprennent l'identité « Signature » en version claire.
7. **Procédure de reprise.** Le README décrit la reprise pas à pas, pour l'agent et pour Jean : les trois contenus, leurs slugs exacts et leurs images. La reprise elle-même est faite au plan 6, sur le serveur de production, avant la bascule DNS.

## Non-objectifs

- **Import automatique depuis WordPress.** Il n'y a que trois contenus à reprendre, dont deux à retravailler. L'agent s'en charge dans l'admin, ce qui vaut mieux qu'un import en code.
- **Redirections modifiables depuis l'admin.** La liste est fixe et liée à l'ancien site. Elle vit dans le code, où elle est testée.
- **Google Search Console** (vérification et envoi du sitemap). Cela se fait après la bascule DNS, au plan 6.
- **Flux RSS.** La spec n'en demande pas, et `/feed/` renvoie vers `/articles`.
- **Pages publiques statiques** (`cacheComponents` / PPR), un report du plan 1. Lighthouse est déjà à 100 et la spec n'en fait pas un objectif. On n'y touche que si une mesure le justifie.

## Anti-objectifs

L'implémentation échoue, même si elle marche techniquement, si :
- **une ancienne URL connue répond 404**, ou passe par plus d'une redirection avant d'arriver ;
- **un environnement autre que la production est indexable.** C'est le cas de la préproduction avant la bascule DNS, et du dev ;
- **le sitemap ou le JSON-LD expose un contenu non publié** : brouillon, révision en attente ou étude de cas masquée ;
- **du contenu d'article ou d'avis est committé.**

## Contraintes

- **URL absolues.** Le front a besoin de l'URL publique du site, `SITE_URL`, déjà utilisée par l'API pour les liens de notification. Le front la lit côté serveur ; elle n'a jamais de valeur committée pour la production.
- **Indexation.** L'indexation est désactivée par défaut. Elle n'est activée que si `SITE_INDEXABLE=true`. Quand elle est désactivée :
  - `robots.txt` répond `Disallow: /` ;
  - toutes les pages portent `noindex`.

  L'admin porte toujours `noindex`.
- **Les redirections sont des 301**, comme l'exige la spec §6.5. Les changements de slug existants gardent leur 308, déjà en place. Une ancienne URL dont l'article a changé de slug depuis peut donc faire deux sauts : 301 puis 308. C'est accepté, car seul le premier saut dépend de ce plan.
- **Données structurées.**
  - Pas de balisage `Review` ni `AggregateRating` pour les avis : Google n'affiche pas les avis qu'une entreprise publie sur elle-même (self-serving reviews). Les avis restent visibles sur la page, sans données structurées.
  - Le JSON-LD est construit à partir des données publiées. Il est échappé pour qu'aucun `</script>` venu d'un contenu ne casse la page.
- **Images de partage.** Elles sont générées par Next.js (`next/og`), en 1200 × 630. Leur texte est le titre seul, sans image distante.
- **Tests.**
  - Tests unitaires de la table de redirections : chaque entrée et chaque motif générique.
  - e2e : une 301 et sa cible pour chaque ancienne URL connue, sans suivre les redirections.
  - e2e : `sitemap.xml` ne contient que du publié, et `robots.txt` change selon `SITE_INDEXABLE`.
  - Lighthouse : seuils inchangés.

## Approches envisagées

| Approche | Avantages | Inconvénients | Décision |
|---|---|---|---|
| **A. Table de redirections dans le code du front, contenus repris par l'agent dans l'admin** | Liste testée et versionnée ; aucun texte dans le dépôt ; réutilise le circuit de révision | La reprise se fait à la main, sur 3 contenus | **Retenue** (choix de Claude ; Jean a confié le « comment ») |
| B. Commande d'import WordPress dans l'API, redirections en base modifiables dans l'admin | Import rejouable | Beaucoup de code pour 3 contenus, dont 2 à réécrire de toute façon ; les redirections échappent aux tests | Écartée |

## Décisions du concepteur (Claude ; Jean peut les corriger)

- Les slugs cibles sont fixés dans le tableau ci-dessus, et la procédure de reprise les impose.
- Les URL WordPress inconnues suivent un motif générique et renvoient vers la rubrique la plus proche, `/articles` par défaut, plutôt que vers une 404.
  - **Exception :** `/wp-admin`, `/wp-login.php` et `/xmlrpc.php` répondent 404, pour ne pas renvoyer les robots d'attaque vers le site.
- Les catégories WordPress sont redirigées ainsi :
  - `missions` vers `/realisations` ;
  - `snippets` et `non-classe` vers `/articles` ;
  - `evenement` vers `/articles/archilan`.

## Précisions après la relecture par le builder

Ce que le code montre déjà :
- **Dates de modification.** Les listes publiques n'exposent pas `updatedAt` (`api/src/Blog/Application/PublicArticleSummary.php`, et le résumé public des études de cas). Le sitemap en a besoin, donc **l'API ajoute `updatedAt`** aux résumés publics des articles et des études de cas, avec leur schéma OpenAPI.
- **Pagination.** La liste publique des articles est paginée par 10 (`ListPublishedArticles.php`). Le sitemap parcourt toutes les pages.
- **Barre finale.** Next.js applique sa redirection de barre finale (308) **avant** `redirects()`. Une ancienne URL `/…/slug/` ferait donc deux sauts. D'où `skipTrailingSlashRedirect: true` dans `web/next.config.ts`, avec des règles qui couvrent les deux graphies. Le site garde des URL sans barre finale : liens, sitemap et canoniques.
- **Métadonnées.** Les pages ont déjà leur `generateMetadata`. Le layout racine n'a pas de `metadataBase`. L'admin porte déjà `noindex`.
- **Configuration du front.** `SITE_URL` n'existe aujourd'hui que côté API. Le front reçoit `SITE_URL` et `SITE_INDEXABLE` dans `compose.yaml`, `compose.e2e.yaml`, `web/.env.example` et le README.

Ce que je décide (choix de Claude) :
- **Redirections.** Elles sont décrites dans un module pur, `legacyRedirects.ts`, testé unitairement et branché dans `redirects()`. La règle `/?p=<id>` passe par une condition `has: query`.
- **URL des pages.** `metadataBase` et `alternates.canonical` viennent d'un helper commun.
- **Configuration manquante.** En production, sans `SITE_URL`, le front refuse de démarrer au lieu de produire des URL fausses.
- **Sitemap indisponible.** Si l'API ne répond pas, le sitemap renvoie une erreur 5xx plutôt qu'un sitemap vide, qui ferait croire aux moteurs que le site n'a plus de pages.
- **Images de partage.** Elles utilisent une police locale et ne font aucun appel réseau.
- **Études de cas.** Leur type schema.org est `CreativeWork`.

## Laissé au builder

- Où vit la table de redirections : `next.config` `redirects()`, ou un middleware/proxy si les motifs l'exigent. Une seule redirection doit suffire, y compris pour la barre finale.
- Le type schema.org exact des études de cas.
- Le gabarit de l'image de partage, dans l'identité « Signature ».
- Le découpage en tâches.

## Tests attendus (bout en bout)

- Chaque ancienne URL du tableau, avec et sans barre finale, répond une 301 directe vers sa nouvelle adresse.
- Une URL WordPress inconnue au format date répond une 301 vers `/articles`. `/wp-login.php` répond 404.
- Pour `sitemap.xml` :
  - il contient un article publié et ne contient pas un brouillon ;
  - il ne contient aucune URL `/admin`.
- `robots.txt` répond `Disallow: /` dans la stack e2e, où `SITE_INDEXABLE` est faux, et indique le sitemap.
- Une page d'article contient un JSON-LD `BlogPosting` valide (titre, date, auteur) et une balise `og:image` qui répond 200 en image.
