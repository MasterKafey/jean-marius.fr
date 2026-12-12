# Anti-spam du formulaire de contact : quarantaine et preuve de travail — conception

Complète la conception du plan 4 (`2026-12-12-plan-4-contact-design.md`) et la spec principale §6.6 : « champ piège plus limitation du débit (pas de CAPTCHA tiers, sauf si le spam l'impose) ».

## Intention

L'ancien WordPress reçoit chaque jour des commentaires de spam automatisés, 43 en attente le 2026-12-12. Le nouveau site n'a pas de commentaires, mais les robots viseront son formulaire de contact. Les trois protections du plan 4 arrêtent les robots simples :
- le champ piège ;
- le jeton signé, qui impose au moins 3 secondes ;
- la limite de 5 messages par heure et par IP.

Les robots qui pilotent un vrai navigateur et changent d'IP passent quand même. Jean ne doit plus recevoir d'e-mail pour du spam, et un vrai prospect ne doit jamais être perdu.

Décision de Jean (2026-12-12) : mettre en place **les deux protections tout de suite**, la quarantaine et la preuve de travail.

## Objectifs

1. **Quarantaine.** Un message jugé suspect reçoit le statut `indesirable`.
   - Il est enregistré, mais ne déclenche **aucun e-mail**.
   - Il n'entre pas dans le badge des non lus.
   - Il apparaît dans un onglet « Indésirables » de l'admin.
   - Jean peut le rendre « Non lu » (« Ce n'est pas du spam ») ou le supprimer.
2. **Preuve de travail (ALTCHA, auto-hébergé).** Le navigateur résout un petit calcul avant l'envoi, sans rien demander au visiteur. L'API vérifie la solution. Un message sans solution valide n'est pas rejeté : il part en quarantaine.
3. **Purge.** Les messages indésirables sont supprimés au bout de 30 jours, au lieu des 12 mois des autres messages.

## Règles de quarantaine (déterministes, testées)

Un message part en quarantaine si **au moins une** de ces conditions est vraie :
- **Balisage dans le message ou l'objet :** une balise HTML (`<a `, `<script`, `</`…) ou du BBCode (`[url`, `[link`).
- **Liens :** au moins 2 URL (`http://`, `https://` ou `www.`) dans le message. Une seule URL reste acceptée, car un prospect peut donner l'adresse de son entreprise.
- **Doublon :** le même message, normalisé (minuscules, espaces réduits), a déjà été reçu dans les 30 derniers jours, quel que soit l'expéditeur.
- **Preuve de travail :** la solution ALTCHA est absente, invalide, expirée ou déjà utilisée.
- **Volume :** au-delà de 20 messages acceptés sur les dernières 24 h, tous expéditeurs confondus, les suivants partent en quarantaine. Cela coupe une vague venue de multiples IP.

Le champ piège et le jeton trop rapide gardent leur comportement du plan 4 : ils renvoient 202 sans rien enregistrer.

Le visiteur voit **toujours** la même confirmation, qu'il soit en quarantaine ou non : on n'informe pas le robot.

## Non-objectifs

- **CAPTCHA tiers** (reCAPTCHA, hCaptcha, Turnstile). La spec les exclut. ALTCHA tourne chez nous.
- **Filtre par mots-clés ou par langue.** Il serait fragile et produirait des faux positifs sur de vrais prospects.
- **Apprentissage automatique.** Disproportionné pour le volume du site.

## Anti-objectifs

L'implémentation échoue, même si elle marche techniquement, si :
- **un vrai message est perdu.** La quarantaine garde tout, et le visiteur sans JavaScript arrive en quarantaine au lieu d'être rejeté ;
- **un message en quarantaine déclenche un e-mail** ou compte dans le badge ;
- **l'agent accède aux messages indésirables.** La règle du plan 4 s'applique : c'est réservé à Jean ;
- **le widget appelle un service externe**, que ce soit un CDN ou une API ALTCHA hébergée.

## Contraintes

- **ALTCHA :**
  - widget `altcha` (npm, licence MIT), servi par le site lui-même ;
  - vérification côté API avec la bibliothèque PHP officielle `altcha-org/altcha`, ou une implémentation HMAC conforme au protocole ;
  - clé HMAC dérivée de `kernel.secret` ;
  - défi valable 20 minutes et à usage unique, ce qui demande un stockage des signatures consommées (cache Symfony) ;
  - difficulté réglée pour moins d'une seconde sur un téléphone moyen.
- **Sans JavaScript :** le formulaire marche toujours (`method="post"`). Le message part en quarantaine, puisqu'il n'a pas de solution.
- **Statut :** `indesirable` s'ajoute à `ContactMessageStatus`. Les transitions possibles :
  - `indesirable` → `non_lu`, par Jean ;
  - `non_lu`, `lu` ou `traite` → `indesirable`, par Jean, avec le bouton « Marquer comme indésirable ».
- **Audit :** les changements de statut sont tracés avec l'identifiant seul, comme au plan 4. La mise en quarantaine à la réception n'est pas auditée, car la réception ne l'est pas.
- **Textes (fixés) :**
  - onglet « Indésirables » ;
  - boutons « Ce n'est pas du spam » et « Marquer comme indésirable » ;
  - libellé de statut « Indésirable ».
- **Tests :**
  - unitaires pour chaque règle de quarantaine et pour la vérification ALTCHA (valide, invalide, expirée, rejouée) ;
  - e2e : un envoi avec JavaScript arrive en « Non lu » et déclenche un e-mail ;
  - e2e : un envoi avec deux liens arrive en « Indésirables », sans e-mail ;
  - e2e : un envoi sans JavaScript arrive en « Indésirables ».

## Approches envisagées

| Approche | Décision |
|---|---|
| **A. Quarantaine par règles déterministes + ALTCHA auto-hébergé, un échec ALTCHA → quarantaine** | **Retenue.** Rien n'est perdu, rien ne part chez un tiers, et les règles sont testables. |
| B. Échec ALTCHA → rejet (422) | Écartée : elle casse le formulaire sans JavaScript et perd de vrais messages. |
| C. Turnstile / hCaptcha | Écartée : ce sont des services tiers, que la spec exclut. |

## Décisions du concepteur (Claude ; Jean peut les corriger)

- Les seuils : 2 URL, 20 messages par 24 h, un doublon sur 30 jours, une purge des indésirables à 30 jours.
- Une seule URL ne suffit pas pour la quarantaine.
- Le volume compte les messages acceptés, pas ceux en quarantaine.

## Précisions après la relecture par le builder

**Ce que le code montre déjà :**
- **Réception d'un message.** `ContactController::submit` traite d'abord le champ piège et le jeton, puis la limite de débit, puis le handler. Le handler enregistre puis notifie sans condition (`SubmitContactMessageHandler.php`). La décision de quarantaine se prend donc dans le handler, qui saute alors la notification.
- **Statuts.** `receive()` impose `non_lu`, et `changeStatus` accepte toute cible. La colonne `status`, en `string(16)`, accepte `indesirable`.
- **Badge.** `countUnread` ne compte que `non_lu` : le badge reste juste.
- **Liste.** `list()` renvoie tout. Elle reçoit un filtre de statut : la liste par défaut exclut `indesirable`, et l'onglet « Indésirables » n'affiche qu'eux (`?statut=indesirable`).
- **Purge.** La purge à 12 mois n'a pas de filtre de statut. Elle gagne une seconde règle : supprimer les `indesirable` de plus de 30 jours.

**Ce que je décide (choix de Claude) :**
- **Règles de quarantaine.** Elles vivent dans une classe pure du domaine, `SpamRules`. Le verdict ALTCHA, qui relève du HTTP, est calculé dans le contrôleur puis transmis au handler.
- **Doublon.** Une colonne `message_hash` stocke l'empreinte du message normalisé. Elle est indexée, et une migration l'ajoute.
- **Volume.** On compte les messages non indésirables des dernières 24 h, avec un index sur `received_at`.
- **Défi ALTCHA.** Il passe par une route du front qui relaie l'API, avec `cache: no-store`, et le widget pointe sur cette route. Tout reste servi par le site.
- **Solution ALTCHA.** Elle voyage dans le formulaire comme le jeton, dans un champ `altcha`.
- **Versions.** Les paquets sont épinglés (npm `altcha`, PHP `altcha-org/altcha`). Le builder vérifie d'abord leur existence et leur API. S'ils manquent, il implémente le protocole HMAC lui-même, côté serveur, avec des tests.
- **Phrase sur les données sous le formulaire.** Elle reste juste : « supprimées au bout de 12 mois » est un maximum, et un indésirable part plus tôt.

## Laissé au builder

- La façon dont le défi arrive au navigateur : intégré au rendu de la page avec le jeton, ou par une route du front qui relaie l'API. La route doit rester servie par le site.
- La difficulté exacte d'ALTCHA.
- Le découpage en tâches.
