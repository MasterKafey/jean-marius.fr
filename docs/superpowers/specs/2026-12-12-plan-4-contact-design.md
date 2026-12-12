# Plan 4 : contact et mentions légales — conception

Complète la spec `2026-12-10-refonte-jean-marius-fr-design.md` (§6.1 Contact et Mentions légales, §6.3 messages de contact, §6.6 Contact). Ce document ne la remplace pas : en cas de doute, la spec fait foi.

## Intention

Le site doit **déclencher des prises de contact** pour des missions d'architecture et de techlead (spec §2). La page Contact est le point d'arrivée de tous les appels à l'action. Elle doit être :
- simple à remplir sur mobile ;
- sûre pour Jean : pas de spam, pas de fuite de données de prospects ;
- éditable comme les autres pages.

Les mentions légales sont une obligation légale. Leur contenu, qui décrit Jean, Dyosis et l'hébergeur, est saisi par Jean dans l'admin.

## Objectifs

1. **Page `/contact`.** Elle se compose des blocs éditables de la page, puis du formulaire, de la disponibilité et des liens Malt et LinkedIn.
2. **Formulaire.** Il contient nom, e-mail, objet et message, et il est protégé contre le spam sans CAPTCHA tiers.
3. **Traitement d'un message.** Il est enregistré en base, puis Jean reçoit une notification par e-mail.
4. **Admin `/admin/messages`.** Elle donne la liste des messages, leur détail et leur statut (non lu, lu ou traité), et permet de les supprimer. Elle est **réservée à Jean**.
5. **Page `/mentions-legales`.** Elle est éditable et apparaît dans le pied de page.
6. **Conservation (RGPD).** Les messages sont supprimés automatiquement au bout de 12 mois, et la page le dit.

## Non-objectifs

- **Accusé de réception par e-mail à l'expéditeur.** Le formulaire servirait alors de relais de spam vers n'importe quelle adresse. L'expéditeur voit seulement une confirmation à l'écran.
- **Répondre depuis l'admin.** Jean répond depuis sa messagerie : la notification contient l'e-mail de l'expéditeur, et le bouton « Répondre » ouvre un `mailto:`.
- **Pièces jointes, prise de rendez-vous et CAPTCHA tiers.** Un CAPTCHA tiers reste possible plus tard, si le spam l'impose (spec §6.6).
- **Redirection de l'ancienne URL `/contact/` de WordPress.** Elle relève du plan 5 (spec §6.5). La nouvelle URL étant `/contact`, l'ancienne aboutit déjà au même endroit.

## Anti-objectifs

L'implémentation échoue, même si elle fonctionne techniquement, si :
- **l'agent peut lire un message de contact ou en connaître le contenu**, par quelque route que ce soit : liste, détail, export ou journal d'audit (décision de Jean, option A) ;
- un message est **perdu silencieusement** parce que l'envoi de l'e-mail a échoué ;
- le formulaire peut **envoyer un e-mail à une adresse choisie par le visiteur** ;
- des textes légaux ou commerciaux sont **committés** : le dépôt est public, et ces textes sont saisis par Jean dans l'admin.

## Contraintes

- **Stack existante.**
  - API Symfony 7.4 en DDD. Un nouveau module `Contact` sous `api/src/Contact/{Domain,Application,Infrastructure}`, en respectant les frontières Deptrac.
  - Front Next.js 16, dans le groupe de routes `app/(site)/` pour les pages publiques et `app/admin/(protected)/` pour l'admin.
- **Pages en blocs.** Ajouter `contact` et `mentions-legales` à `PageKey` (`api/src/Pages/Domain/PageKey.php`), avec la même mécanique de révisions que les autres pages : une modification de l'agent devient une révision que Jean valide. Les types de blocs existants suffisent ; Mentions légales utilise des blocs de texte riche.
- **Rôles.**
  - Toutes les routes admin des messages sont **réservées au propriétaire**. L'agent reçoit un 403 « Action réservée au compte de Jean. ».
  - Le contrôle se fait dans la couche application ou domaine, pas seulement dans l'interface.
  - L'entrée « Messages » de la navigation admin n'apparaît pas pour l'agent.
- **Journal d'audit.** Les actions sur les messages (changement de statut, suppression) peuvent être tracées. Le journal **ne contient jamais** le nom, l'e-mail, l'objet ni le message, seulement l'identifiant et l'action.
- **Envoi d'e-mails.**
  - Symfony Mailer, configuré par `MAILER_DSN`. L'adresse de notification est donnée par une variable d'environnement, par exemple `CONTACT_NOTIFY_TO`, sans valeur committée.
  - Mailpit tourne dans la stack de développement et dans la stack e2e.
  - L'envoi se fait **après** l'enregistrement. S'il échoue, le message reste en base, l'échec est journalisé et l'expéditeur voit quand même la confirmation.
  - Le transport réel de production (SMTP ou fournisseur transactionnel) est choisi au déploiement.
- **Anti-spam** (spec §6.6 : champ piège et limitation du débit) :
  - **Champ piège.** Il est invisible pour un humain et ignoré par les lecteurs d'écran : `aria-hidden` sur son conteneur, `tabindex=-1` et `autocomplete="off"`. S'il est rempli, l'API répond comme un succès mais n'enregistre rien ni n'envoie rien, pour ne pas informer le robot.
  - **Délai minimal.** Un délai minimal de remplissage, de l'ordre de 3 secondes, se mesure avec un jeton horodaté et signé, émis au rendu du formulaire. Un envoi trop rapide est traité comme le champ piège.
  - **Limite de débit.** Elle est fixée par IP cliente, par exemple 5 envois par heure, avec le composant `symfony/rate-limiter` déjà installé. Au-delà, l'API répond 429 avec « Trop de messages envoyés. Réessayez dans une heure. ».
  - **IP cliente.** Le formulaire passe par une Server Action Next.js, si bien que l'API voit l'IP du conteneur web. Le front doit donc transmettre l'IP du visiteur par un en-tête de confiance que seul le front peut poser. Le choix du mécanisme revient au builder (proxys de confiance, en-tête signé, etc.), mais un visiteur ne doit pas pouvoir falsifier son IP pour contourner la limite.
- **Validation.**
  - Tous les champs sont obligatoires. L'e-mail doit être valide.
  - Longueurs maximales : nom 100, objet 150, message 5 000 caractères.
  - Les messages d'erreur sont en français, au format 422 existant. Les retours à la ligne sont normalisés, comme ailleurs dans l'API.
- **Accessibilité et mobile** (spec §5) :
  - libellés visibles et cibles de 44 px ;
  - erreurs reliées aux champs (`aria-invalid`, `aria-describedby`) ;
  - confirmation dans `role="status"` ;
  - le formulaire fonctionne avant l'hydratation (`method="post"`) ;
  - aucune boîte de dialogue du navigateur.
- **RGPD.**
  - Une commande console supprime les messages de plus de 12 mois. Elle est lancée chaque jour par un cron documenté (voir les décisions du concepteur).
  - Une phrase sous le formulaire, saisie par Jean comme bloc ou fixée par le code (au choix du builder), dit à quoi servent les données et combien de temps elles sont gardées.
- **Dépôt public.** Les données de démonstration et les tests n'utilisent que des valeurs fictives. Aucun SIRET, aucune adresse réelle.

## Approches envisagées

| Approche | Avantages | Inconvénients | Décision |
|---|---|---|---|
| **A. Contact et Mentions légales en pages à blocs, et un nouveau module `Contact` pour les messages** | Réutilise tout le plan 3 (révisions, éditeur, API publique). Les textes restent hors du dépôt. | Deux clés de page de plus ; la page Contact combine des blocs et un formulaire fixe. | **Retenue** : une seule façon raisonnable de faire. |
| B. Pages codées en dur | Plus simple à écrire. | Les textes légaux finissent dans le dépôt public et ne sont plus éditables depuis l'admin, ce qui est contraire à la spec §6.3. | Écartée. |

| Accès de l'agent aux messages | Décision |
|---|---|
| **A. Aucun : seul Jean voit les messages** | **Retenue (décision de Jean).** |
| B. Lire et trier | Écartée : un outil tiers verrait les données des prospects. |
| C. Voir le nombre et le statut, sans le contenu | Écartée. |

## Ce qui est décidé

- **Données d'un message** : identifiant, nom, e-mail, objet, message, date de réception et statut (`non_lu`, `lu` ou `traite`).
- **Ordre de la liste** : non lus d'abord, puis du plus récent au plus ancien.
- **Ouverture d'un message** : l'ouvrir ne change pas son statut. Jean le marque « lu » ou « traité » explicitement.
- **Statuts et suppression** :
  - Jean peut passer d'un statut à l'autre dans les deux sens.
  - Supprimer un message demande une confirmation dans la page.
- **E-mail de notification** :
  - Il est envoyé à `CONTACT_NOTIFY_TO`, avec l'objet préfixé « [jean-marius.fr] ».
  - Il contient le nom, l'e-mail, l'objet, le message et un lien vers le message dans l'admin.
  - `Reply-To` est l'e-mail de l'expéditeur. `From` est une adresse du site fixée par la configuration, jamais l'adresse de l'expéditeur.
- **Badge de messages non lus** : l'admin affiche leur nombre à côté de « Messages », pour Jean seulement.
- **Page Contact, ordre de rendu** :
  1. les blocs de la page (accroche, texte) ;
  2. le formulaire ;
  3. la disponibilité, avec le composant existant ;
  4. les liens Malt et LinkedIn, pris dans la même source que le pied de page.

  Si la page n'a encore aucun bloc, elle affiche un titre par défaut « Contact » et le formulaire.
- **Mentions légales** :
  - lien « Mentions légales » dans le pied de page ;
  - si la page est vide, elle affiche un texte de repli neutre qui dit que la page est en cours de rédaction.

## Décisions du concepteur (après relecture)

Les choix suivants sont les miens, pas ceux de Jean, qui peut les corriger :

- **Réception d'un message.** Elle n'est **pas** inscrite au journal d'audit, car le visiteur n'a ni compte ni rôle et `ActorRole` reste inchangé. Seules les actions de Jean y sont inscrites : changement de statut et suppression, avec l'identifiant seul.
- **Lecture du journal.** Le journal d'audit n'a aucune route de lecture dans l'API : l'agent ne peut donc rien y lire. Si une telle route apparaît plus tard, elle devra exclure les événements `Contact` pour l'agent.
- **Purge et envoi d'e-mails.**
  - La purge est une commande console, appelée chaque jour par un cron documenté dans le README. Il n'existe pas encore de planificateur dans le projet, et le conteneur de production sera défini au déploiement.
  - `symfony/mailer` est ajouté, car il n'est pas encore installé.
- **Limite de débit.** Elle est configurable par variable d'environnement. La stack e2e la règle pour pouvoir tester le refus (429) sans gêner les autres scénarios.
- **Échec de la notification.** Il n'y a ni rejeu ni file d'attente : l'échec est journalisé, et le badge « non lus » de l'admin suffit à rattraper un message.

## Laissé au builder

- Le mécanisme exact de transmission de l'IP cliente du front vers l'API, sous la contrainte ci-dessus.
- Le format et la signature du jeton de délai minimal.
- Si la phrase RGPD sous le formulaire est un bloc éditable ou un texte fixé par le code.
- Le découpage en tâches, les tests de bout en bout et Lighthouse sur `/contact`.

## Tests attendus (bout en bout)

- un visiteur envoie un message, voit la confirmation, Jean le voit dans l'admin et Mailpit a reçu la notification ;
- le champ piège rempli donne une confirmation affichée, mais aucun message enregistré ni envoyé ;
- l'agent reçoit un 403 sur `/api/admin/messages`, et « Messages » n'apparaît pas dans sa navigation ;
- Jean marque un message comme lu puis traité, puis le supprime ;
- au-delà de la limite de débit, le visiteur voit le message 429 ;
- `/mentions-legales` est accessible depuis le pied de page, en mode clair et en mode sombre.
