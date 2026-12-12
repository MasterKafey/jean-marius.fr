# Plan 4 : contact et mentions légales — plan d'implémentation

> **Pour les agents :** sous-skill requis : superpowers:subagent-driven-development (recommandé) ou superpowers:executing-plans pour exécuter ce plan tâche par tâche. Les étapes utilisent des cases à cocher (`- [ ]`) pour le suivi.

**But :** un visiteur écrit à Jean depuis `/contact`. Le message est enregistré, notifié par e-mail et visible par Jean seul dans l'admin. Les mentions légales sont éditables.

**Architecture :**
- Un nouveau module DDD `Contact` gère les messages. Il comprend :
  - un agrégat `ContactMessage` ;
  - un dépôt Doctrine ;
  - des routes admin réservées à Jean ;
  - une route publique d'envoi, avec anti-spam et notification par Symfony Mailer.
- Contact et Mentions légales deviennent deux nouvelles clés du module Pages et réutilisent toute la mécanique de blocs et de révisions du plan 3.
- Le front ajoute :
  - les pages publiques `/contact` et `/mentions-legales` ;
  - l'admin `/admin/messages`.

**Stack technique :**
- API : Symfony 7.4, PHP 8.4, Doctrine XML, Deptrac, `symfony/rate-limiter` (déjà installé), `symfony/mailer` (à ajouter).
- Développement et e2e : Mailpit.
- Front : Next.js 16 avec Server Actions.
- Tests : PHPUnit et Infection côté API, Vitest côté front, Playwright pour l'e2e, Lighthouse CI.

**Spec :**
- `docs/superpowers/specs/2026-12-12-plan-4-contact-design.md`, approuvée par Jean ;
- la spec principale `docs/superpowers/specs/2026-12-10-refonte-jean-marius-fr-design.md` : §6.1, §6.3 et §6.6.

## Contraintes globales

- **Dépôt public.**
  - Aucun secret, tarif, SIRET ou adresse réelle.
  - Les données de démonstration et les tests utilisent des valeurs fictives (`@e2e.test`, `example.com`).
  - Les textes légaux sont saisis par Jean dans l'admin et ne sont jamais committés.
- **Accès aux messages.** L'agent n'a **aucun** accès aux messages de contact : liste, détail, compteur, statut et suppression lui renvoient 403 « Action réservée au compte de Jean. ». Le contrôle se fait dans la couche application.
- **Journal d'audit.**
  - Seules les actions de Jean y sont inscrites : `contact_message.status_changed` et `contact_message.deleted`.
  - Une entrée contient l'identifiant et le statut, jamais le nom, l'e-mail, l'objet ni le message.
  - La réception d'un message n'est pas auditée.
- **Champs du formulaire et messages d'erreur.**
  - Les champs sont `name`, `email`, `subject` et `message`, tous obligatoires.
  - Longueurs maximales :

    | Champ | Maximum |
    |---|---|
    | `name` | 100 |
    | `subject` | 150 |
    | `message` | 5 000 |

  - Un champ vide donne « Ce champ est obligatoire. ».
  - Un e-mail invalide donne « Adresse e-mail invalide. ».
  - Un champ trop long donne « %d caractères maximum. ».
  - Le texte est normalisé (CRLF → LF, trim) par `Fields::text`, comme ailleurs.
- **Statuts.** Ce sont `non_lu`, `lu` et `traite`, libellés « Non lu », « Lu » et « Traité ». Ouvrir un message ne change pas son statut.
- **Anti-spam.**
  - **Champ piège `website`.** S'il est rempli, l'API répond 202 et n'enregistre ni n'envoie rien.
  - **Jeton de formulaire.** Il est absent, invalide, âgé de moins de 3 secondes ou de plus de 2 heures ? Même traitement : 202 silencieux.
  - **Limite de débit.**
    - Par défaut 5 envois par heure et par IP cliente. Le nombre se règle avec `CONTACT_RATE_LIMIT`.
    - Au-delà : 429 avec le message « Trop de messages envoyés. Réessayez dans une heure. ».
    - Seuls les envois qui passent le champ piège et le jeton consomment le quota.
- **IP cliente.**
  - **Côté front :** la Server Action lit l'entrée la plus à droite de `x-forwarded-for`, celle posée par l'unique proxy de confiance. Elle l'envoie dans `X-Client-Ip`, avec `X-Contact-Proxy-Key: <CONTACT_PROXY_SECRET>`.
  - **Côté API :** `X-Client-Ip` n'est pris en compte que si la clé correspond (`hash_equals`). Sinon, l'API utilise l'IP de la requête.
  - Les deux variables d'environnement ont des valeurs factices en développement et en e2e, et aucune valeur réelle n'est committée.
- **E-mail de notification.**
  - Destinataire : `CONTACT_NOTIFY_TO`. Expéditeur : `CONTACT_NOTIFY_FROM`, l'adresse du site. `Reply-To` : l'e-mail du visiteur.
  - Objet : `[jean-marius.fr] <objet du message>`.
  - Corps : nom, e-mail, objet, message, et un lien `<SITE_URL>/admin/messages/<id>`.
  - L'envoi a lieu après l'enregistrement. En cas d'échec, l'erreur est journalisée sans données personnelles, et l'API répond quand même 202.
- **Messages affichés au visiteur.**
  - Confirmation, dans `role="status"` : « Merci, votre message est bien parti. Je vous réponds sous 48 heures ouvrées. »
  - Phrase sous le formulaire : « Vos données servent uniquement à vous répondre. Elles sont supprimées au bout de 12 mois. »
- **Conservation.** La commande `app:contact:purge` supprime les messages reçus il y a plus de 12 mois. Elle est lancée chaque jour par un cron, documenté dans le README.
- **Formulaires et interface.**
  - Le formulaire est en `method="post"` et fonctionne avant l'hydratation.
  - Libellés visibles, cibles de 44 px, `aria-invalid` et `aria-describedby`.
  - Aucune boîte de dialogue du navigateur. La suppression se confirme dans la page.
- **Commits.**
  - Conventional Commits en français, en minuscules après le type (commitlint `subject-case`).
  - En-tête et chaque ligne du corps ≤ 100 caractères.
  - Trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- **Environnement local.**
  - Toujours `DB_PORT=5433`.
  - Ne jamais toucher aux conteneurs `archilan-*`.

## Points de vigilance pour la relecture

Les cinq conditions les plus susceptibles de toucher un vrai visiteur :
1. **Visiteur sans JavaScript, ou formulaire envoyé avant l'hydratation.** L'envoi doit aboutir et la confirmation s'afficher. Test : Task 4, `submits without JavaScript`.
2. **Envoi qui échoue côté API (422, 429, API indisponible).** Le visiteur garde son texte et voit le message d'erreur à côté du champ ou dans une alerte. Rien n'est perdu. Test : Task 4, `keeps the typed message when the API refuses or is down`.
3. **Message très long, avec des retours à la ligne et des caractères spéciaux** (`<script>`, émojis). Il doit être enregistré tel quel, affiché en texte brut dans l'admin et dans l'e-mail, sans interprétation HTML. Tests : Task 2, `notification body is plain text and keeps line breaks` ; Task 5, `renders the message as text, not HTML`.
4. **Double clic sur « Envoyer ».** Il ne doit produire qu'un seul message : le bouton est désactivé pendant l'envoi. Test : Task 4, `disables the button while sending`.
5. **Jean ouvre un message qui vient d'être purgé ou supprimé dans un autre onglet.** Il doit voir une page 404 propre à l'admin, sans erreur 500. Test : Task 5, `shows not found for a deleted message`.

---

### Task 1 : module Contact, agrégat, persistance et admin réservée à Jean

**Fichiers :**
- À créer, sous `api/src/Contact/` :
  - `Domain/` : `ContactMessage.php`, `ContactMessageContent.php`, `ContactMessageStatus.php`, `ContactMessageEvent.php`, `ContactMessageNotFound.php`, `ContactMessageRepository.php`, `InvalidContactMessage.php` ;
  - `Application/` : `ListContactMessages.php`, `GetContactMessage.php`, `CountUnreadContactMessages.php`, `ChangeContactMessageStatus{,Handler}.php`, `DeleteContactMessage{,Handler}.php`, `PurgeContactMessages{,Handler}.php`, `ContactMessageView.php` ;
  - `Infrastructure/` :
    - `Doctrine/{DoctrineContactMessageRepository.php, mapping/*.orm.xml}` ;
    - `Http/Admin/{ContactMessagesController.php, Schema/*}` ;
    - `Console/PurgeContactMessagesCommand.php`.
- Également à créer : `api/migrations/Version20261212000001.php`, qui crée la table `contact_messages` avec un index sur `(status, received_at)`.
- À modifier : `deptrac.yaml`, pour déclarer le module `Contact`.
- Tests : `api/tests/{Unit,Integration}/Contact/**`.

**Interfaces :**
- Utilise :
  - `Shared\Domain\Actor` et `ActorRole` ;
  - `Shared\Domain\Forbidden` ;
  - `RevisionRules::assertOwner(Actor)` ;
  - `Shared\Domain\Validation\Fields` ;
  - l'audit générique via `AuditableEvent`.
- Fournit :
  - `ContactMessage::receive(ContactMessageId|string $id, ContactMessageContent $content, \DateTimeImmutable $at): self` ;
  - `changeStatus(Actor, ContactMessageStatus, \DateTimeImmutable): void` ;
  - `ContactMessageRepository::{save, get(string $id), delete, list(): list<ContactMessage>, countUnread(): int, deleteReceivedBefore(\DateTimeImmutable): int}`.
- Routes, toutes réservées à Jean :

  | Méthode | Route | Corps | Réponse |
  |---|---|---|---|
  | `GET` | `/api/admin/contact-messages` | | 200 `ContactMessageView[]`, non lus d'abord puis `receivedAt` décroissant |
  | `GET` | `/api/admin/contact-messages/unread-count` | | 200 `{count:int}` |
  | `GET` | `/api/admin/contact-messages/{id}` | | 200 `ContactMessageView` |
  | `POST` | `/api/admin/contact-messages/{id}/status` | `{status}` | 200 `ContactMessageView` |
  | `DELETE` | `/api/admin/contact-messages/{id}` | | 204 |

  Un id inconnu donne 404.
- `ContactMessageView` : `{id, name, email, subject, message, status, receivedAt}`.

- [ ] **Étape 1 : écrire les tests qui échouent.**
  - **Tests unitaires :**
    - `testReceiveNormalisesAndValidatesFields` : CRLF → LF ; un champ vide donne « Ce champ est obligatoire. » ; le nom fait au plus 100 caractères, l'objet 150 et le message 5 000 (« %d caractères maximum. ») ; l'e-mail invalide donne « Adresse e-mail invalide. ».
    - `testNewMessageIsUnread`.
    - `testOnlyOwnerChangesStatus` : l'agent obtient `Forbidden`.
    - `testStatusCanGoBackAndForth`.
    - `testAuditEventCarriesIdAndStatusOnly` : la charge utile de l'événement n'a que les clés `id` et `status`.
  - **Tests d'intégration :**
    - `testAgentGets403OnEveryRoute`, qui couvre les 5 routes.
    - `testListPutsUnreadFirstThenNewest`.
    - `testUnreadCount`.
    - `testDeleteRemovesAndReturns204`.
    - `testUnknownIdGives404`.
    - `testPurgeDeletesOnlyMessagesOlderThan12Months` : un message reçu 12 mois et 1 jour avant est supprimé, un message reçu 11 mois et 29 jours avant est gardé ; la commande affiche le nombre supprimé.
- [ ] **Étape 2 : lancer les tests.**
  - Commande : `DB_PORT=5433 docker compose run --rm api composer qa:tests`.
  - Attendu : échec, les classes n'existent pas.
- [ ] **Étape 3 : implémenter.**
  - Calquer la structure du module `Reviews`.
  - La date de réception est de type `received_at TIMESTAMPTZ`.
  - Le statut est un enum `string` stocké en `VARCHAR(16)`.
- [ ] **Étape 4 : lancer `composer qa`.**
  - Attendu : PASS, avec Deptrac sans violation, la couverture et le MSI au moins aux seuils actuels.
- [ ] **Étape 5 : commit** `feat(contact): messages de contact réservés à Jean`.

### Task 2 : envoi public, anti-spam et notification e-mail

**Fichiers :**
- À créer :
  - `api/src/Contact/Application/{SubmitContactMessage,SubmitContactMessageHandler}.php` ;
  - `api/src/Contact/Domain/ContactNotifier.php` (port) ;
  - `api/src/Contact/Infrastructure/{Mail/MailerContactNotifier.php, Http/PublicApi/ContactController.php, Http/PublicApi/FormToken.php, Http/PublicApi/ClientIp.php, Http/PublicApi/ContactThrottle.php, Http/PublicApi/Schema/*}`.
- À modifier :
  - `api/composer.json`, pour ajouter `symfony/mailer` ;
  - `api/config/packages/{mailer.yaml, rate_limiter.yaml}` ;
  - `api/.env`, avec des valeurs factices : `MAILER_DSN=smtp://mailpit:1025`, `CONTACT_NOTIFY_TO=jean@example.com`, `CONTACT_NOTIFY_FROM=site@example.com`, `CONTACT_PROXY_SECRET=dev-only-secret`, `CONTACT_RATE_LIMIT=5`, `SITE_URL=http://localhost:3000` (base du lien vers l'admin) ;
  - `compose.yaml` et `compose.e2e.yaml`, pour ajouter un service `mailpit` (image `axllent/mailpit`, avec l'interface sur le port 8025 en développement) ;
  - le contrat OpenAPI (dump).
- Tests : `api/tests/{Unit,Integration}/Contact/Submit*`.

**Interfaces :**
- Utilise : Task 1 (`ContactMessage::receive` et le dépôt).
- Fournit :
  - `GET /api/contact/form-token` → 200 `{token: string}`. Le jeton est l'horodatage d'émission, signé en HMAC-SHA256 avec `kernel.secret`.
  - `POST /api/contact` avec le corps `{name, email, subject, message, website, token}` :
    - 202 `{status: "received"}` ;
    - 422 si des champs sont invalides ;
    - 429 au-delà de la limite.
  - En-têtes de confiance : `X-Client-Ip` et `X-Contact-Proxy-Key`.

- [ ] **Étape 1 : écrire les tests qui échouent** (tests d'intégration, avec le transport Mailer `null://` ou `in-memory` et les assertions Mailer de Symfony) :
  - `testValidSubmissionStoresUnreadMessageAndSendsOneEmail` :
    - le message est enregistré et une notification part ;
    - l'e-mail a pour destinataire `CONTACT_NOTIFY_TO`, pour expéditeur `CONTACT_NOTIFY_FROM` et pour `Reply-To` l'e-mail du visiteur ;
    - son objet est `[jean-marius.fr] <objet>` et son corps contient le lien `/admin/messages/<id>`.
  - `testNotificationBodyIsPlainTextAndKeepsLineBreaks` : un message contenant `<script>` et des retours à la ligne donne un corps `text/plain` qui contient ce texte littéralement, sans partie HTML.
  - `testHoneypotFilledGives202AndStoresNothing`.
  - `testMissingTooFreshOrExpiredTokenGives202AndStoresNothing` : un jeton émis 1 seconde avant est refusé, un jeton émis 2 heures et 1 minute avant aussi. L'horloge est contrôlée.
  - `testInvalidFieldsGive422WithFrenchMessages`.
  - `testSixthSubmissionInAnHourGives429` : le corps contient « Trop de messages envoyés. Réessayez dans une heure. », et la limite est réglée par `CONTACT_RATE_LIMIT`.
  - `testClientIpHeaderIgnoredWithoutValidProxyKey` : deux IP dans `X-Client-Ip` sans clé partagent le même quota, alors qu'avec la clé chacune a le sien.
  - `testMailerFailureStillGives202AndKeepsMessage` : un transport qui lève une exception donne quand même 202, le message est enregistré, et le journal ne contient aucune donnée personnelle.
- [ ] **Étape 2 : lancer `composer qa:tests`.** Attendu : échec.
- [ ] **Étape 3 : implémenter.**
  - **Limiteur :** il s'appelle `contact`, utilise la politique `sliding_window`, une limite `%env(int:CONTACT_RATE_LIMIT)%` et un intervalle d'une heure.
  - **Ordre de traitement :**
    1. champ piège et jeton : réponse 202 silencieuse s'ils échouent ;
    2. limite de débit ;
    3. validation ;
    4. enregistrement ;
    5. notification.
  - **Notification :** elle passe par le port `ContactNotifier`, avec une implémentation Mailer dans l'infrastructure.
- [ ] **Étape 4 : lancer `composer qa`, puis `pnpm api:generate` dans `web/`.** Attendu : PASS, et `qa:api` à jour.
- [ ] **Étape 5 : commit** `feat(contact): envoi public protégé et notification par e-mail`.

### Task 3 : pages `contact` et `mentions-legales`

**Fichiers :**
- À modifier :
  - `api/src/Pages/Domain/PageKey.php`, pour ajouter `Contact = 'contact'` et `MentionsLegales = 'mentions-legales'` ;
  - tout `match` ou liste exhaustive sur `PageKey`, à trouver avec `grep -rn "PageKey::" api/src` ;
  - `web/src/features/pages-admin/types.ts` et la liste `/admin/pages`, où les libellés sont « Contact » et « Mentions légales ».
- À créer : `api/migrations/Version20261212000002.php`, qui insère les deux pages vides (`content` vaut `{"seoTitle":null,"description":null,"blocks":[]}` ou la forme vide existante, et `version` vaut 1). Cette migration est idempotente : `ON CONFLICT DO NOTHING`.
- Tests : `AdminPagesTest`, `PublicPagesTest` et le test de la liste admin.

**Interfaces :**
- Fournit :
  - `GET /api/pages/contact` et `GET /api/pages/mentions-legales`, qui renvoient 200 avec `blocks: []` tant que les pages sont vides ;
  - la même édition et les mêmes révisions que les autres pages.

- [ ] **Étape 1 : écrire les tests qui échouent.**
  - `testContactAndLegalPagesExistEmptyAfterMigration`.
  - `testAgentEditOfLegalPageBecomesRevision`.
  - Front : la liste `/admin/pages` affiche « Contact » et « Mentions légales ».
- [ ] **Étape 2 : lancer les tests.** Attendu : échec.
- [ ] **Étape 3 : implémenter.**
- [ ] **Étape 4 : lancer `composer qa` et `pnpm qa`.** Attendu : PASS.
- [ ] **Étape 5 : commit** `feat(pages): pages contact et mentions légales`.

### Task 4 : pages publiques `/contact` et `/mentions-legales`

**Fichiers :**
- À créer :
  - `web/src/app/(site)/contact/page.tsx` ;
  - `web/src/app/(site)/mentions-legales/page.tsx` ;
  - `web/src/features/contact/{ContactForm.tsx, ContactForm.module.css, actions.ts, clientIp.ts, messages.ts}` et leurs tests.
- À modifier :
  - `web/src/features/site/navigation.ts` : `CONTACT.href` vaut `/contact`, et on ajoute `LINKEDIN_URL: string | null = null`, que Jean renseignera ;
  - `web/src/features/site/SiteFooter.tsx`, pour ajouter le lien « Mentions légales » ;
  - `web/.env.example`, pour ajouter `CONTACT_PROXY_SECRET`.

**Interfaces :**
- Utilise :
  - Task 2 (`GET /api/contact/form-token` et `POST /api/contact`) ;
  - Task 3 (les pages) ;
  - `renderBlockPage`, `requirePage` et `pageMetadata` de `features/pages/sitePage` ;
  - `AvailabilityBadge` et `getAvailability` ;
  - `MALT_URL`.
- Fournit :
  - `submitContact(prev: ContactState, data: FormData): Promise<ContactState>`, une Server Action ;
  - `clientIpFrom(forwardedFor: string | null): string | null`, qui renvoie l'entrée la plus à droite après trim, ou `null`.

**Ordre de rendu de `/contact` :**
1. les blocs de la page, avec le titre par défaut « Contact » si la page n'a aucun bloc ;
2. le formulaire, avec les libellés « Nom », « E-mail », « Objet » et « Message » et le bouton « Envoyer » ;
3. la phrase sur les données ;
4. la disponibilité ;
5. les liens « Malt », plus « LinkedIn » si `LINKEDIN_URL` n'est pas `null`.

**Repli de `/mentions-legales` :** si la page n'a aucun bloc, elle affiche « Les mentions légales sont en cours de rédaction. ».

- [ ] **Étape 1 : écrire les tests qui échouent** (Vitest) :
  - `clientIpFrom` : `"1.1.1.1, 2.2.2.2"` → `"2.2.2.2"` ; `null` → `null` ; `" "` → `null`.
  - `submitContact` :
    - il envoie `X-Client-Ip` et `X-Contact-Proxy-Key` ;
    - sur 202, il renvoie l'état de confirmation ;
    - sur 422, il associe les erreurs aux champs ;
    - sur 429, il renvoie le message de la limite ;
    - si l'API est indisponible, il renvoie « Le message n'a pas pu être envoyé. Réessayez dans quelques minutes. » ;
    - dans tous les cas d'échec, il renvoie les valeurs saisies.
  - `ContactForm` :
    - `submits without JavaScript` : c'est un `form` en `method="post"` avec `action`, et le jeton est dans un champ caché ;
    - `keeps the typed message when the API refuses or is down` ;
    - `disables the button while sending` ;
    - le champ piège `website` est dans un conteneur `aria-hidden`, avec `tabIndex=-1` et `autoComplete="off"` ;
    - la confirmation exacte apparaît dans `role="status"` et la phrase sur les données est présente.
  - Pages :
    - `/contact` affiche les blocs, puis le formulaire, la disponibilité et Malt, sans LinkedIn quand la valeur est `null` ;
    - `/mentions-legales` affiche le repli quand la page n'a aucun bloc ;
    - le pied de page contient le lien « Mentions légales » ;
    - « Contact » dans l'en-tête mène à `/contact`.
- [ ] **Étape 2 : lancer `cd web && pnpm test`.** Attendu : échec.
- [ ] **Étape 3 : implémenter.**
  - `/contact` est rendue dynamiquement, car un jeton frais est lu à chaque requête.
- [ ] **Étape 4 : lancer `pnpm qa`.** Attendu : PASS.
- [ ] **Étape 5 : commit** `feat(web): pages contact et mentions légales`.

### Task 5 : admin des messages

**Fichiers :**
- À créer :
  - `web/src/app/admin/(protected)/messages/{page.tsx, [id]/page.tsx}` ;
  - `web/src/features/messages-admin/{MessageList.tsx, MessageDetail.tsx, StatusActions.tsx, DeleteMessage.tsx, actions.ts, adminReads.ts, labels.ts}` et leurs tests.
- À modifier : `web/src/app/admin/(protected)/AdminNav.tsx`, pour ajouter le lien « Messages » en `ownerOnly: true`, avec le nombre de non lus.

**Interfaces :**
- Utilise : les routes de la Task 1 et le module partagé `features/admin/serverActions.ts`.
- Fournit : `changeMessageStatus` et `deleteMessage`, deux Server Actions qui vérifient la session.

**Liste :**
- Colonnes : statut en texte (« Non lu », « Lu » ou « Traité »), nom, objet, date de réception (heure de Paris).
- Ordre : celui de l'API.

**Détail :**
- Il affiche le message en texte brut, avec ses retours à la ligne conservés.
- Le lien « Répondre » ouvre `mailto:<email>?subject=Re%3A%20<objet>`.
- Les boutons « Marquer comme lu », « Marquer comme traité » et « Marquer comme non lu » n'affichent que les statuts différents du statut actuel.
- « Supprimer » ouvre une confirmation dans la page, avec « Confirmer la suppression » et « Annuler », puis renvoie vers la liste avec « Message supprimé. ».

**Navigation :**
- « Messages » n'apparaît que pour Jean.
- Le badge affiche le nombre de non lus. Il est masqué à 0, et son libellé accessible est « 3 messages non lus ».
- Si le compteur ne peut pas être lu, la navigation s'affiche sans badge.

- [ ] **Étape 1 : écrire les tests qui échouent.**
  - `hides Messages from the agent`.
  - `shows the unread badge to the owner and hides it at 0`.
  - `renders the message as text, not HTML` : un message contenant `<b>x</b>` affiche les balises comme du texte.
  - `offers only the other statuses`.
  - `confirms before deleting` : aucune requête n'est envoyée avant « Confirmer la suppression ».
  - `shows not found for a deleted message` : un 404 de l'API donne `notFound()`.
  - `agent visiting /admin/messages gets the owner-only message` : l'API répond 403, et la page affiche « Action réservée au compte de Jean. ».
- [ ] **Étape 2 : lancer `pnpm test`.** Attendu : échec.
- [ ] **Étape 3 : implémenter.**
  - Suivre le modèle des écrans `avis` : formulaires en `method="post"`, et messages d'état dans `role="status"` ou `role="alert"`.
- [ ] **Étape 4 : lancer `pnpm qa`.** Attendu : PASS.
- [ ] **Étape 5 : commit** `feat(admin): messages de contact`.

### Task 6 : bout en bout, Lighthouse, seed et README

**Fichiers :**
- À créer :
  - `web/e2e/contact.spec.ts` ;
  - `api/src/Contact/Infrastructure/Console/SeedContactE2eCommand.php`, qui ne tourne qu'en `APP_ENV=test` et crée un message fictif lu et un message fictif non lu.
- À modifier :
  - `compose.e2e.yaml`, pour appeler le seed et ajouter `CONTACT_RATE_LIMIT=3` et `CONTACT_PROXY_SECRET` (factice) sur l'API comme sur le web ;
  - `web/lighthouserc.json`, pour ajouter `/contact` sans toucher aux seuils ;
  - `web/e2e/layout.spec.ts`, pour ajouter `/contact` et `/mentions-legales` en clair et en sombre ;
  - `README.md`.

- [ ] **Étape 1 : écrire les specs Playwright** (projets `mobile` et `desktop`, sélecteurs par libellés accessibles, chaque projet utilisant ses propres valeurs uniques) :
  - `visitor sends a message, owner sees it unread and Mailpit received the notification` : la spec interroge l'API Mailpit `GET /api/v1/messages` et vérifie l'objet `[jean-marius.fr] …`.
  - `honeypot submission shows confirmation but stores nothing`.
  - `agent gets 403 and no Messages link`.
  - `owner marks a message read, then processed, then deletes it`.
  - `fourth submission from the same client is refused with the French message` : la limite e2e est de 3, et la spec fixe une `X-Client-Ip` propre au test pour ne pas gêner les autres.
  - `legal notice is reachable from the footer`.
- [ ] **Étape 2 : README.**
  - Variables : `MAILER_DSN`, `SITE_URL`, `CONTACT_NOTIFY_TO`, `CONTACT_NOTIFY_FROM`, `CONTACT_PROXY_SECRET` (commune à l'API et au web), `CONTACT_RATE_LIMIT`.
  - Mailpit sur `http://localhost:8025`.
  - La ligne cron quotidienne : `php bin/console app:contact:purge`.
  - La règle « l'agent n'a aucun accès aux messages ».
  - Les pages `contact` et `mentions-legales` dans le guide de pilotage par un agent.
- [ ] **Étape 3 : lancer** la stack e2e, puis `pnpm e2e` et `pnpm lhci`, puis `composer qa` et `pnpm qa`. Attendu : tout passe, et Lighthouse garde ses seuils.
- [ ] **Étape 4 : commit** `test: e2e du contact et des mentions légales`.

---

## Couverture de la spec

| Exigence | Tâches |
|---|---|
| Formulaire nom, e-mail, objet et message, avec anti-spam (champ piège et limite de débit) | 2, 4, 6 |
| Messages enregistrés en base, puis notification par e-mail | 1, 2, 6 |
| Admin des messages, statut lu ou traité, réservée à Jean (option A) | 1, 5, 6 |
| Page Contact éditable : liens Malt et LinkedIn, disponibilité rappelée | 3, 4 |
| Mentions légales éditables, liées dans le pied de page | 3, 4, 6 |
| RGPD : purge à 12 mois et information sous le formulaire | 1, 4, 6 |
| Journal d'audit sans données personnelles, réception non auditée | 1 |
| Aucun accusé de réception à l'expéditeur, `From` jamais celui du visiteur | 2 |
| Tests de bout en bout du formulaire (spec §7) | 6 |
