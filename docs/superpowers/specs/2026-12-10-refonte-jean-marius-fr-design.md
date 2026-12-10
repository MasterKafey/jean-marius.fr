# Refonte de jean-marius.fr — Design

Date : 2026-12-10 · Auteur : Jean Marius (avec Claude)

## 1. Intention

jean-marius.fr est aujourd'hui un WordPress (thème Astra) qui présente Jean Marius comme « développeur web / formateur / expert Symfony ». Il ne fait plus actuel, ne génère pas de prises de contact, et son référencement est faible.

Le nouveau site doit :

1. **Vendre** un positionnement précis : *architecte / techlead qui industrialise la production de code assistée par agents IA* (garde-fous exécutables, DDD/CQRS, qualité outillée). Cible : CTO et responsables techniques, en remote ou hybride Lyon/Clermont.
2. **Être bien référencé.**
3. **Être piloté par une IA.** Jean demande « rédige un article sur X » ou « passe-moi en disponible », et un agent (Claude via Chrome MCP, ou via l'API) le fait.

Le site est lui-même une preuve du positionnement : un code propre (TDD, DDD), un contenu produit par des agents sous garde-fous. Le site le dit explicitement.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Déclencher des prises de contact pour des missions d'architecture et de techlead.
- Afficher partout une disponibilité à jour, modifiable à un seul endroit.
- Reprendre les ~9 articles WordPress sans perdre leur référencement (301).
- Permettre à un agent de créer et modifier tout le contenu, en brouillon par défaut.

**Non-objectifs**
- Multilingue : français uniquement.
- Synchronisation automatique avec Malt (pas d'API ; page qui bloque les lectures automatiques). Malt est tenu à jour par l'agent via Chrome, à la demande.
- Commentaires sur les articles, newsletter, comptes visiteurs.
- Offre « sites vitrines ».

**Anti-objectifs** (le projet échoue même s'il « marche ») :
- « Symfony » ou « développeur web » dans le titre ou l'accroche : ça brouille le positionnement.
- Disponibilité absente, fausse ou périmée.
- Un agent qui publie quelque chose sans que Jean l'ait voulu (publication directe désactivée par défaut).
- Un dépôt de mauvaise qualité : les prospects techniques peuvent le regarder.
- Une perte de référencement sur les URL existantes.

## 3. Contexte et contenu existant

- Site actuel : https://jean-marius.fr. Catégories Missions (5), Snippets (3) et Evènement (1, ArchiLAN). Dernier article : 2026-04-18 (« Odin »). Page Contact avec formulaire. E-mail jean.marius@dyosis.com ; LinkedIn ; Malt https://www.malt.fr/profile/jeanmarius.
- Profil : certifié Symfony 6 Advanced (SensioLabs, 2022), Bac+5 Supinfo, freelance (Dyosis) depuis 2018, Principal Engineer chez Montelux (fintech) de 2024 à 2026, Tech Lead/Architecte sur une plateforme média (6 M de visites par mois) depuis avril 2026, plus de 150 développeurs formés, 7 avis à 5/5 sur Codeur.
- **Preuve principale : archilan.fr.** 141 400 lignes de PHP, 149 800 lignes de TS/TSX, 97 200 lignes de test, 1 173 PR, 124 releases et 53 epics, en 6,5 mois, seul avec des agents.
- **Source des textes : le dossier de prospection de Jean** (document privé, 2026-11-22). Ce qu'on en reprend :
  - Phrase de positionnement, la même partout : « J'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise. »
  - Trois messages, dans cet ordre : (1) le problème : les équipes produisent beaucoup plus de code avec les assistants, et personne ne sait plus ce qui entre en prod ; (2) ce que Jean installe : des garde-fous exécutables et un découpage en specs qu'un agent exécute sans dériver ; (3) la preuve : archilan.fr, chiffres à l'appui.
  - Mots interdits dans les titres et accroches : développeur PHP, Symfony, full stack, « X ans d'expérience ». Mots à tenir : architecte, techlead, industrialisation, qualité outillée, agents de code, DDD, CQRS, dette maîtrisée.
  - Garde-fous à citer nommément : PHPStan niveau max avec strict-rules, règle d'architecture DDD exécutable, Rector en gate bloquant, suite complète parallélisée avant chaque PR, train de release hebdomadaire automatisé.
  - Chiffres archilan.fr complets (616 classes PHPUnit, 297 suites front, ratio test/code de 69 % côté API, environ 180 PR par mois, 832 fichiers de story, stack Symfony/DDD + Next.js + Python + Go). Phrase de clôture : « le volume n'est pas le mérite ; le mérite, c'est qu'à ce débit rien n'est entré en prod sans passer les gates ».
  - Modalités : remote ou hybride depuis Clermont-Ferrand (Lyon et Paris ponctuellement), missions de 3 à 12 mois, audit court au forfait comme porte d'entrée.
  - Réponses aux objections : base de la FAQ de la page Offre.
  - **Aucun tarif n'apparaît sur le site** (**choix de Claude**).

## 4. Approches envisagées

| Approche | Pour | Contre | Décision |
|---|---|---|---|
| Garder WordPress, nouveau thème | Le moins cher | Ne prouve rien à un CTO ; même outil qu'aujourd'hui | Écartée |
| Symfony monolithe (Twig + EasyAdmin) | Simple, rapide | Ne correspond pas au souhait de Jean | Non retenue |
| Astro/Next + CMS headless (Payload/Strapi) | Admin toute faite | Stack hors positionnement, deux briques étrangères | Écartée |
| **API REST Symfony (TDD + DDD, PostgreSQL) + Next.js** | Stack de Jean, belle démonstration d'architecture, rendu serveur pour le référencement | Plus de travail (admin à écrire) | **Choisie par Jean** |

**Admin :** dans Next.js sous `/admin`, et **pas EasyAdmin**. Toutes les écritures passent par l'API et le domaine, donc les règles métier ne sont jamais contournées. Choix de Jean.

## 5. Architecture (décidée)

- **Back :** Symfony (version stable courante), API REST JSON, PostgreSQL. Conception DDD (domaine, application, infrastructure) développée en TDD. Le domaine porte les règles, par exemple « un article publié a un titre, un slug unique, une description de référencement ».
- **Mobile first et responsive (décision de Jean)** : CSS écrit d'abord pour mobile (à partir de 360 px de large), puis enrichi par des media queries `min-width` ; aucun défilement horizontal ; zones tactiles d'au moins 44 × 44 px. Cela vaut pour le site public **et** pour l'admin, afin que Jean puisse valider une révision ou changer sa disponibilité depuis son téléphone. Lighthouse est mesuré en émulation mobile.
- **Front :** Next.js (App Router), rendu côté serveur ou génération statique avec revalidation pour les pages publiques ; `/admin` protégé.
- **Hébergement :** un VPS unique avec Docker Compose et Traefik (TLS Let's Encrypt) : PostgreSQL, API et Next.js. Déploiement par la CI. Le fournisseur reste à choisir par le builder (Hetzner ou OVH) ; voir §9.
- **Dépôt et CI/CD :** **dépôt GitHub public** pour que les prospects puissent lire le code source (décision de Jean). CI/CD sur **GitHub Actions** (voir §8.1). Comme le dépôt est public, aucun secret ne doit y figurer : les secrets passent par GitHub Secrets, et une détection de secrets est une gate bloquante.

## 6. Fonctionnalités

### 6.1 Pages publiques
- **Accueil :** accroche sur le positionnement ; badge de disponibilité ; bloc preuve archilan.fr avec ses chiffres ; 3 ou 4 références ; avis sélectionnés ; appel à l'action vers Contact. Une mention : « ce site est maintenu avec des agents IA sous garde-fous ».
- **Offre :** industrialisation du code assisté par agents, architecture DDD/CQRS, reprise de projets et dette, audit, CI/CD ; modalités (remote ou hybride) ; formation en offre secondaire. Symfony, PHP, React, Node, etc. dans le détail des compétences.
- **Réalisations :** liste et page détail d'étude de cas (contexte, actions, chiffres, stack).
- **Articles :** liste paginée, filtre par catégorie, page article.
- **À propos :** parcours, certification, formation donnée.
- **Contact :** formulaire (nom, e-mail, objet, message) avec anti-spam ; liens Malt et LinkedIn ; disponibilité rappelée.
- **Mentions légales.**

### 6.2 Disponibilité
Une valeur unique : `disponible` | `disponible_a_partir_de(date)` | `en_mission`, plus un message court optionnel. Elle est affichée dans le bandeau ou l'en-tête, sur l'accueil et sur la page contact. Quand la date de « disponible à partir de » est passée, le site affiche automatiquement « disponible ».

### 6.3 Admin (`/admin`)
- Articles : brouillon → en relecture → publié (et dépublié) ; catégories ; image de couverture ; contenu en Markdown ; titre et description de référencement ; date de publication. **Une date future vaut publication programmée** : l'article n'apparaît qu'à cette date, et le front revalide en conséquence (**choix de Claude**).
- Études de cas : mêmes états et mêmes champs de référencement.
- **Pages fixes éditables (décision de Jean)** : Accueil, Offre, À propos, et les textes de Contact et Réalisations. Chaque page est une suite ordonnée de **blocs typés** (exemples : accroche, texte riche Markdown, liste de chiffres, mise en avant d'étude de cas, sélection d'avis, FAQ, appel à l'action). Les blocs sont ajoutés, réordonnés, modifiés et supprimés depuis l'admin. Le front a un composant par type de bloc. Le jeu exact de types est laissé au builder, à partir des maquettes.
- Avis clients : texte, auteur, source, sélection pour affichage.
- Disponibilité.
- Messages de contact : liste et statut lu/traité.
- Référencement des pages fixes : titre et description.
- Réglage « l'agent peut publier directement » (désactivé par défaut).
- Journal : chaque modification enregistre son auteur (Jean ou agent) et sa date.

### 6.4 Pilotage par agent
- Deux comptes : **Jean** (tous les droits) et **agent** (créer, modifier, passer en relecture ; publier seulement si le réglage est activé ; pas de suppression, pas de gestion des comptes).
- **Révisions (décision de Jean)** : tout contenu publiable (article, étude de cas, page fixe) a une **version en ligne** et au plus une **révision en attente**. Quand l'agent modifie un contenu déjà publié, il crée ou met à jour la révision en attente. La version en ligne ne change pas tant que Jean ne l'a pas validée. L'admin affiche les différences entre révision et version en ligne, avec les actions valider et rejeter. Les modifications de Jean s'appliquent directement, mais il peut aussi passer par une révision. Ce modèle fait partie du domaine dès le départ.
- **Actions immédiates** : un petit nombre d'actions que Jean demande explicitement s'appliquent sans relecture, même faites par l'agent : **disponibilité** et **sélection des avis affichés**. Elles restent tracées dans le journal.
- **Identité** : l'agent ne doit jamais agir sous le compte de Jean. Via Chrome MCP, il utilise un **profil Chrome dédié** connecté avec le compte agent. Via l'API, il utilise un jeton personnel révocable rattaché au compte agent (**choix de Claude**). L'admin doit rester utilisable par automatisation de navigateur : libellés clairs, pas d'interactions fragiles.
- Le contenu est stocké en Markdown (simple à écrire pour un agent).

### 6.5 Référencement
- Métadonnées par page (titre, description, Open Graph) ; images de partage générées automatiquement.
- Données structurées JSON-LD : Person, ProfessionalService, BlogPosting, et avis si conforme aux règles de Google.
- `sitemap.xml` et `robots.txt` générés ; URL canoniques.
- **Redirections 301** de toutes les anciennes URL WordPress (articles `/AAAA/MM/JJ/slug/`, catégories `/category/x/`, `/contact/`) vers les nouvelles.
- Lighthouse CI avec des seuils ; Google Search Console (vérification et soumission du sitemap).

### 6.6 Contact
Les messages sont enregistrés en base et une notification part par e-mail vers Jean. Anti-spam : champ piège plus limitation du débit (pas de CAPTCHA tiers, sauf si le spam l'impose).

## 7. Migration
- Import des 9 articles WordPress (contenu, dates, catégories, images) via l'API REST WordPress ou un export, puis conversion en Markdown.
- Table de correspondance ancienne URL → nouvelle URL pour les 301.
- Bascule DNS une fois le nouveau site validé ; le WordPress reste accessible le temps de vérifier.

## 8. Qualité attendue
- Back en TDD : tests unitaires du domaine, tests d'intégration de l'API. Analyse statique au niveau maximal raisonnable.
- Front : lint et typage strict ; tests des parcours critiques (publication d'un article, changement de disponibilité, envoi du formulaire de contact).
- Dépôt git public ou montrable : README clair, décisions d'architecture notées.

### 8.1 CI/CD et quality gates (demande de Jean : « plus de quality gates »)
Toutes les gates sont **bloquantes** sur chaque pull request (checks requis par la protection de branche). Aucune fusion sur la branche principale sans pipeline vert. Ce sont les mêmes garde-fous que ceux que Jean vend (voir le dossier de prospection), et la page Offre peut renvoyer vers ce pipeline.

**Back (Symfony)**
- PHPStan au niveau max avec strict-rules (et phpstan-symfony et phpstan-doctrine).
- Règles d'architecture DDD exécutables : le domaine ne dépend ni de Symfony ni de Doctrine, et les couches respectent leur sens de dépendance (Deptrac ou équivalent).
- Rector en mode `--dry-run` : un diff fait échouer la gate.
- Style de code (PHP-CS-Fixer) en mode vérification.
- PHPUnit parallélisé (unitaires, intégration, API), avec un seuil de couverture minimal sur le domaine et l'application.
- Tests de mutation (Infection) sur le domaine, avec un seuil de MSI.
- `composer audit` : aucune vulnérabilité connue.
- Schéma Doctrine valide, et migrations jouées sur une base vierge.

**Front (Next.js)**
- TypeScript strict (`tsc --noEmit`), ESLint sans avertissement, Prettier en vérification.
- Tests unitaires et de composants.
- Tests de bout en bout (Playwright) des parcours critiques contre la stack complète en Docker : publication d'un article, validation d'une révision, changement de disponibilité, formulaire de contact, redirections 301.
- Lighthouse CI avec des seuils (performance, accessibilité, bonnes pratiques, SEO) sur l'accueil, un article et la page Offre.
- `npm audit` : aucune vulnérabilité haute ou critique.

**Transverse**
- Contrat d'API : spécification OpenAPI générée par le back, client typé du front généré depuis elle. Un écart fait échouer la CI.
- Messages de commit conventionnels, vérifiés.
- Build des images Docker et scan de vulnérabilités (Trivy ou équivalent).
- Détection de secrets dans le dépôt (gitleaks ou équivalent).

**Déploiement**
- Sur la branche principale : build et push des images taguées, puis déploiement sur le VPS (migrations jouées automatiquement).
- Contrôle de santé après déploiement, et retour automatique à la version précédente en cas d'échec.
- Releases taguées avec un changelog généré à partir des commits.
- Les seuils précis (couverture, MSI, scores Lighthouse) sont fixés par le builder et ne peuvent que monter.

## 9. Laissé au builder
- Fournisseur du VPS et dimensionnement ; stockage des images (disque local avec volume Docker par défaut).
- Bibliothèques précises : auth (session + jeton API), éditeur Markdown, génération des images de partage, envoi d'e-mails (SMTP ou fournisseur transactionnel).
- Identité visuelle : sobre et technique, clair et sombre. Proposée par le builder sous forme de maquettes à faire valider par Jean avant l'intégration (**choix de Claude**, Jean n'a pas encore donné d'orientation visuelle).
- Rédaction des textes : partir du dossier de prospection, puis faire valider par Jean.
- Découpage en lots et ordre de livraison. **Pas d'échéance imposée** (Jean) : livrer le périmètre complet, mais dans un ordre qui permet une mise en ligne utile tôt si possible.
