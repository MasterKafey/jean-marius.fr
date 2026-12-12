# Anti-spam du contact : quarantaine et preuve de travail — plan d'implémentation

> **Pour les agents :** sous-skill requis : superpowers:subagent-driven-development (recommandé) ou superpowers:executing-plans pour exécuter ce plan tâche par tâche. Les étapes utilisent des cases à cocher (`- [ ]`) pour le suivi.

**But :** un spam ne déclenche plus jamais d'e-mail ni ne compte dans le badge, et aucun vrai message n'est perdu.

**Architecture :**
- Le module `Contact` de l'API gagne :
  - un statut `indesirable` ;
  - une classe pure `SpamRules` ;
  - une empreinte du message pour repérer les doublons ;
  - un vérificateur ALTCHA.

  Le handler d'envoi décide de la quarantaine et, dans ce cas, ne notifie pas.
- Le front ajoute :
  - le widget ALTCHA, servi par le site, avec une route qui relaie le défi de l'API ;
  - un onglet « Indésirables » dans l'admin des messages.

**Stack technique :** Symfony 7.4 / PHP 8.4, Doctrine XML, cache Symfony, `altcha-org/altcha` (PHP) ; Next.js 16 et `altcha` (npm). Tests : PHPUnit, Infection, Vitest, Playwright.

**Spec :**
- `docs/superpowers/specs/2026-12-12-contact-antispam-design.md`, approuvée par Jean le 2026-12-12 ;
- la conception du plan 4 ;
- la spec principale, §6.6.

## Contraintes globales

**Dépôt public**
- Aucun secret ni texte réel. Les tests n'utilisent que des valeurs fictives (`@e2e.test`, `example.com`).

**Quarantaine**
- Un message part en quarantaine si au moins une de ces règles s'applique :
  - balise HTML (`<` suivi d'une lettre ou de `/`) ou BBCode (`[url`, `[link`, insensible à la casse) dans l'objet ou le message ;
  - **au moins 2** URL (`http://`, `https://` ou `www.`) dans le message ;
  - même message normalisé déjà reçu dans les **30 jours** (normalisation : minuscules, espaces réduits à un seul, bords coupés) ;
  - preuve ALTCHA absente, invalide, expirée ou déjà utilisée ;
  - **20** messages non indésirables déjà reçus sur les **24 h** glissantes (le 21e et les suivants partent en quarantaine).
- Un message en quarantaine :
  - est enregistré au statut `indesirable` ;
  - ne déclenche **aucun e-mail** ;
  - ne compte pas dans le badge ;
  - renvoie au visiteur la même réponse 202 qu'un message normal.
- Le champ piège et le jeton trop rapide gardent leur comportement du plan 4 : 202 et rien n'est enregistré.

**ALTCHA**
- Clé HMAC dérivée de `kernel.secret`. Défi valable **20 minutes**, solution à **usage unique** (signature conservée en cache le temps de sa validité).
- Aucun appel à un service ou à un CDN externe. Le widget est servi par le site.
- Sans JavaScript, le formulaire fonctionne toujours, et le message part en quarantaine.

**Admin et données**
- Réservé à Jean : l'agent reçoit 403 sur toutes les routes, comme au plan 4. L'audit ne garde que `{id, status}`.
- Textes exacts :
  - statut « Indésirable » ;
  - onglet « Indésirables » ;
  - boutons « Ce n'est pas du spam » (vers `non_lu`) et « Marquer comme indésirable ».
- Purge : les `indesirable` de plus de **30 jours** sont supprimés, les autres messages à 12 mois comme avant.

**Stack locale**
- `DB_PORT=5433`, `MAILPIT_PORT=8026`. Ne jamais toucher aux conteneurs `archilan-*`. La stack e2e est le projet `jean-marius-e2e`.

**Conventions**
- Commits en français, sujet en minuscules après `type(scope): `, lignes de 100 caractères au plus.
- Trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Un vrai prospect qui donne un seul lien** (le site de son entreprise). Il arrive en « Non lu » et Jean reçoit l'e-mail. Testé en Task 1.
2. **Un message légitime renvoyé deux fois** par le même visiteur. Le second est un doublon, donc indésirable, mais le premier reste « Non lu ». Testé en Task 1.
3. **Une solution ALTCHA rejouée** sur un second envoi. Le second envoi part en quarantaine. Testé en Task 2.
4. **Le visiteur sans JavaScript.** Il voit la confirmation, et son message est en « Indésirables », pas perdu. Testé en Task 5.
5. **Un message remis en « Non lu » par Jean** n'est jamais purgé à 30 jours. Testé en Task 1.

---

### Task 1 : statut `indesirable`, règles de quarantaine et purge

**Files :**
- Modify :
  - `api/src/Contact/Domain/{ContactMessageStatus,ContactMessage,ContactMessageRepository}.php`
  - `api/src/Contact/Application/{SubmitContactMessage,SubmitContactMessageHandler,ListContactMessages,PurgeContactMessages,PurgeContactMessagesHandler}.php`
  - le dépôt Doctrine et son mapping XML
  - le contrôleur admin et ses schémas OpenAPI
- Create :
  - `api/src/Contact/Domain/SpamRules.php`
  - `api/src/Contact/Domain/MessageFingerprint.php`
  - une migration (colonne `message_hash`, index sur `message_hash` et `received_at`, reprise des lignes existantes)
- Tests : unitaires (`SpamRulesTest`, `MessageFingerprintTest`, `ContactMessageTest`) et intégration (envoi, liste, purge)

**Interfaces :**
- Produit :
  - `ContactMessageStatus::Spam = 'indesirable'` ;
  - `SpamRules::hasMarkup(string $subject, string $message): bool` et `SpamRules::hasTooManyLinks(string $message): bool` (seuil 2) ;
  - `MessageFingerprint::of(string $message): string` (sha256 du message normalisé) ;
  - `ContactMessage::receive(…, bool $quarantined)` : statut `Spam` si `true` ;
  - côté dépôt : `existsWithFingerprintSince(string $hash, \DateTimeImmutable $since): bool`, `countNotSpamSince(\DateTimeImmutable $since): int`, `list(?ContactMessageStatus $only)` et `deleteSpamReceivedBefore(\DateTimeImmutable $before): int`.
- `SubmitContactMessage` reçoit `bool $proofValid`, calculé par la Task 2 ; d'ici là, le contrôleur passe `true`. Le handler met en quarantaine si une règle s'applique, enregistre, puis ne notifie que si le message n'est pas en quarantaine.
- La route admin `GET /api/admin/contact-messages` accepte `?statut=indesirable`. Sans filtre, elle exclut `indesirable`.

**Étapes :**
- [ ] **Étape 1 : tests unitaires qui échouent.**
  - `SpamRules` :
    - `<a href="x">`, `</b>`, `[URL=x]` → balisage ;
    - `3 < 4` et `a<b` → pas de balisage ;
    - une URL → non ;
    - deux URL (`https://a.example`, `www.b.example`) → oui.
  - `MessageFingerprint` : `"  Bonjour\n\nJEAN "` et `"bonjour jean"` donnent la même empreinte.
  - `ContactMessage` : `receive(..., quarantined: true)` donne le statut `indesirable` ; le passage de `indesirable` à `non_lu` est tracé avec `{id, status}`.
- [ ] **Étape 2 : implémenter le domaine**, le mapping et la migration.
- [ ] **Étape 3 : tests d'intégration qui échouent.**
  - Un message avec une seule URL → `non_lu`, et un e-mail est envoyé (spy sur `ContactNotifier`).
  - Deux URL → `indesirable`, aucun e-mail.
  - Le même texte renvoyé → le second `indesirable`, le premier reste `non_lu`.
  - 21e message en 24 h → `indesirable`, avec l'horloge simulée et 20 messages non indésirables créés avant.
  - La liste admin sans filtre exclut `indesirable`, et `?statut=indesirable` ne renvoie qu'eux.
  - Le badge ignore `indesirable`.
  - La purge à J+31 supprime un `indesirable` et garde un `non_lu` de même date, ainsi qu'un ancien `indesirable` remis en `non_lu`.
  - L'agent reçoit 403 sur la liste filtrée.
- [ ] **Étape 4 : implémenter** le handler, le dépôt, la liste, la purge et le contrôleur. Régénérer le contrat : `composer openapi:dump` puis `pnpm api:generate`.
- [ ] **Étape 5 : lancer `composer qa`** (complet, Infection compris), puis commit `feat(contact): quarantaine des messages indésirables sans notification`.

### Task 2 : preuve de travail ALTCHA côté API

**Files :**
- Modify : `api/composer.json`, après vérification que `altcha-org/altcha` existe et fait l'affaire. Sinon, implémenter le protocole HMAC v1 dans `Infrastructure` et le documenter.
- Create :
  - `api/src/Contact/Infrastructure/Http/PublicApi/ProofOfWork.php` (émission et vérification)
  - la route `GET /api/contact/challenge`
- Modify : `ContactController::submit`, qui lit le champ `altcha` et passe `proofValid` au handler.
- Tests : unitaires et d'intégration.

**Interfaces :**
- `GET /api/contact/challenge` renvoie le JSON de défi ALTCHA (`algorithm`, `challenge`, `maxnumber`, `salt`, `signature`), avec `Cache-Control: no-store`. Le défi est valable 20 minutes et `maxnumber` vaut **50 000** au départ.
- `ProofOfWork::verify(?string $payload): bool`. Il renvoie faux si la preuve est absente, mal formée, mal signée, expirée ou déjà vue. La signature est consommée dans un pool de cache dédié, avec une durée de vie de 20 minutes.
- `POST /api/contact` accepte un champ facultatif `altcha` (chaîne base64), décrit dans le schéma OpenAPI.

**Étapes :**
- [ ] **Étape 1 : tests qui échouent.**
  - Une solution calculée dans le test, en résolvant le défi par force brute (petit `maxnumber` injecté), est valide.
  - Signature altérée → invalide.
  - Défi expiré (horloge à +21 min) → invalide.
  - Même solution utilisée deux fois → la seconde est invalide.
  - Champ absent → invalide, et le message part en `indesirable`.
  - Solution valide et message propre → `non_lu`.
- [ ] **Étape 2 : implémenter.** La clé est dérivée de `kernel.secret` avec un préfixe de contexte (`contact-altcha`). Le pool de cache est déclaré dans `config/packages/cache.yaml`.
- [ ] **Étape 3 : `composer qa`** complet, contrat régénéré, puis commit `feat(contact): preuve de travail altcha vérifiée par l'api`.

### Task 3 : widget ALTCHA dans le formulaire

**Files :**
- Modify : `web/package.json`, avec `altcha` à une version épinglée.
- Create : `web/src/app/contact/challenge/route.ts`, une route GET qui relaie `GET /api/contact/challenge` avec `no-store` et un délai de 5 s.
- Modify :
  - `web/src/features/contact/ContactForm.tsx` (widget `<altcha-widget challengeurl="/contact/challenge">`, chargé côté client seulement)
  - `web/src/features/contact/actions.ts` (transmet `altcha`)
- Tests : Vitest pour l'action et la route.

**Interfaces :**
- Consomme la route de la Task 2.
- L'action transmet `altcha: string | undefined` dans le corps de `POST /api/contact`.

**Étapes :**
- [ ] **Étape 1 : tests qui échouent.**
  - L'action transmet `altcha` quand le champ est présent et l'omet quand il est absent.
  - La route relaie le JSON et renvoie 503 quand l'API ne répond pas.
  - Le formulaire rend encore `method="post"` et reste utilisable sans le widget, qui ne bloque jamais la soumission.
- [ ] **Étape 2 : implémenter.**
  - Le widget est importé dynamiquement côté client : aucun script tiers, aucun CDN.
  - Il est configuré pour résoudre automatiquement, en mode invisible ou au chargement, sans case à cocher à cliquer.
  - Ses textes visibles éventuels sont en français.
- [ ] **Étape 3 : `pnpm qa`**, puis commit `feat(web): preuve de travail invisible sur le formulaire de contact`.

### Task 4 : onglet « Indésirables » de l'admin

**Files :**
- Modify :
  - `web/src/features/messages-admin/{labels.ts,StatusActions.tsx,actions.ts,adminReads.ts}`
  - `web/src/app/admin/(protected)/messages/page.tsx`
- Tests : Vitest.

**Interfaces :**
- Consomme : `?statut=indesirable` et le statut `indesirable` (Task 1).

**Étapes :**
- [ ] **Étape 1 : tests qui échouent.**
  - La page a deux onglets, « Messages » et « Indésirables ». Ce sont de vrais liens, avec `aria-current` sur l'onglet actif.
  - L'onglet « Indésirables » liste uniquement `indesirable`.
  - Le détail d'un indésirable propose « Ce n'est pas du spam », qui le passe à `non_lu`.
  - Le détail d'un autre message propose « Marquer comme indésirable ».
  - Le libellé du statut est « Indésirable ».
  - L'agent voit toujours « Action réservée au compte de Jean. ».
- [ ] **Étape 2 : implémenter**, en réutilisant les helpers de `features/admin/serverActions.ts`.
- [ ] **Étape 3 : `pnpm qa`**, puis commit `feat(admin): onglet des messages indésirables`.

### Task 5 : e2e et README

**Files :**
- Modify :
  - `web/e2e/contact.spec.ts` (le helper d'attente de 3 s reste)
  - `README.md`

**Étapes :**
- [ ] **Étape 1 : nouveaux scénarios e2e.**
  - Envoi avec JavaScript, attente de la résolution du widget, message propre : il est « Non lu » dans l'admin, et Mailpit a reçu la notification.
  - Envoi avec deux liens : il est dans « Indésirables », et Mailpit n'a rien reçu pour cet objet.
  - Envoi sans JavaScript : la confirmation s'affiche, et le message est dans « Indésirables ».
  - Jean clique « Ce n'est pas du spam » : le message passe dans « Messages ».

  Les scénarios existants du plan 4 restent verts. Leurs envois avec JavaScript arrivent en « Non lu ». Le test sans JavaScript du plan 4 est adapté : sa confirmation reste, et son message est en « Indésirables ».
- [ ] **Étape 2 : README.** Mettre à jour la section anti-spam :
  - les cinq règles et leurs seuils ;
  - la preuve de travail auto-hébergée ;
  - l'effet sans JavaScript ;
  - la purge à 30 jours ;
  - comment ajuster `maxnumber`.
- [ ] **Étape 3 : lancer** `pnpm e2e` (mobile et desktop), `pnpm lhci` avec les seuils inchangés et la page `/contact` incluse, `composer qa` et `pnpm qa`. Puis commit `test(contact): e2e de la quarantaine et de la preuve de travail` et `docs: anti-spam du formulaire de contact`.
