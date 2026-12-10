# Plan 1 : bilan, décisions et reports

Plan 1 (socle + disponibilité) est terminé sur la branche `feat/plan-1-socle` (17429bb..54cb447). Ce document garde les décisions prises pendant l'exécution et ce que les plans suivants doivent reprendre.

## Décisions prises pendant l'exécution

| # | Décision | Si c'était une erreur |
|---|---|---|
| R1 | En env de test, l'horloge est un `MockClock` (`config/services_test.yaml`), injecté partout | petit changement de configuration de test |
| R2 | Vitest remplace `server-only` par un module vide | configuration seulement |
| R3 | Les Server Components async sont testés via `render(await Composant())` | style de test seulement |
| R4 | Next 16 : `src/proxy.ts` au lieu de `middleware.ts` | renommer un fichier |
| R5 | Publication (création du dépôt, push, protection de `main`) seulement avec l'accord explicite de Jean | — |
| R6 | Noms de tests PHP en camelCase (règle PHP-CS-Fixer) | renommage mécanique |
| R7 | Port Postgres local `DB_PORT=5433` (5432 occupé chez Jean) ; défaut 5432 | — |
| R8 | Limiteur de connexion IP + e-mail, et mots de passe d'au moins 16 caractères | fenêtre de force brute pour des mots de passe faibles, que la règle interdit |
| R9 | Mot de passe des comptes e2e : `e2e-password-0123456789` (jetable, tests uniquement) | — |
| — | Toutes les routes sont dynamiques (badge dans le layout racine) | TTFB plus élevé sur les futures pages SEO |
| — | Pas de jeton personnel pour le compte propriétaire | Jean utilise sa session navigateur |
| — | « 1er » pour le premier du mois | revenir en arrière en une ligne |
| — | Création, révocation de jeton et déconnexion non journalisées dans le plan 1 | journal moins complet sur le cycle de vie des jetons |
| — | Badge public lu en `no-store` (plus de cache de données ni de tag) | un appel API par page vue |
| — | Dépôt `jean-marius.fr`, licence « tous droits réservés, code consultable » | renommer le dépôt ; passer en licence libre plus tard est facile |

## À reprendre dans les plans suivants

### Plan 2 (contenus et révisions)
- Schémas de violations par endpoint (l'enum `Violation.field` ne couvre que la disponibilité) ; ajouter `forbidden` au contrat et documenter les 403 des routes réservées au propriétaire.
- Réponses JSON pour 404/405 sous `/api` (listener d'erreurs partagé).
- Helper `requireSession()` : chaque page protégée vérifie elle-même la session (layout et page s'exécutent en parallèle).
- Restreindre le client `publicApi` (Proxy) aux verbes HTTP (`then` est intercepté).
- Décider de l'isolation Deptrac entre contextes (AuditLog dépend déjà d'Availability\Domain) ; seuils de qualité dédupliqués ; exclusions Infection.
- Clé étrangère `api_tokens → accounts` (avec la suppression de compte) ; détection de violation d'unicité par code SQLSTATE plutôt que par texte.
- Journaliser émission/révocation de jeton si le journal doit couvrir l'identité.
- Accessibilité du formulaire : annoncer à nouveau un 2e enregistrement réussi, `aria-invalid` sur les boutons radio.
- Petits restes : fuite du dossier temporaire de `check-api-schema.mjs`, attente `networkidle` dans `layout.spec.ts`, helper de contrat sans `oneOf/anyOf`.

### Plan 3 (maquettes et pages en blocs)
- Badge en double (en-tête + accueil) et zone « Disponibilité » vide quand l'API ne répond pas ; badge public au-dessus de l'en-tête admin (passer par des layouts de groupes de routes).

### Plans 4–5 (journal, SEO)
- Avant les pages d'articles : rendu partiel (`cacheComponents`/PPR avec le badge dans un `Suspense`) ou layout de groupe de routes, pour que les pages SEO soient statiques.

### Plan 6 (mise en production)
- **Limiteur de connexion** : l'action de login Next doit transmettre l'IP du client (`X-Forwarded-For`) et `framework.trusted_proxies` doit couvrir Traefik **et** le conteneur web ; sinon le limiteur ne voit que l'IP du conteneur web (risque de blocage du compte de Jean). Ajouter un limiteur par IP (clé IPv6 /64).
- Rehash du mot de passe à la connexion ; commande de purge des jetons expirés ; clé de cache du hash factice.
- Test négatif du garde-fou prod du Kernel ; refuser aussi la valeur de dev connue de `APP_SECRET` ; `.env.example` avec un `DATABASE_URL` de prod ; `!.env.example` dans `web/.gitignore`.
- `HEALTHCHECK` des images prod, `/api/health` qui vérifie la base ; image API non-root ; `.dockerignore` (tests et scripts hors de l'image) ; `apt-get upgrade` non reproductible (épingler le digest de base).
- Stack e2e de l'API sur la cible prod plutôt que dev + bind mount ; EntityManager fermé après violation d'unicité avec des workers.

### Première exécution sur GitHub
- Les SHA épinglés, la syntaxe `[[allowlists]]` de gitleaks et l'action Trivy ne seront prouvés qu'au premier run ; la protection de `main` doit exiger les 10 checks.
