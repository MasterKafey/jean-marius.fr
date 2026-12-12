/** Champs du formulaire de contact, dans l'ordre d'affichage. */
export const CONTACT_FIELDS = ["name", "email", "subject", "message"] as const;
export type ContactField = (typeof CONTACT_FIELDS)[number];
export type ContactValues = Record<ContactField, string>;

export const CONTACT_LABELS: Record<ContactField, string> = {
  name: "Nom",
  email: "E-mail",
  subject: "Objet",
  message: "Message",
};

/** Longueurs maximales de l'API (`ContactMessageContent`, colonne e-mail). */
export const CONTACT_MAX_LENGTHS: Record<ContactField, number> = {
  name: 100,
  email: 180,
  subject: 150,
  message: 5000,
};

export const CONTACT_SENT_MESSAGE =
  "Merci, votre message est bien parti. Je vous réponds sous 48 heures ouvrées.";
export const CONTACT_DATA_NOTICE =
  "Vos données servent uniquement à vous répondre. Elles sont supprimées au bout de 12 mois.";
export const CONTACT_UNAVAILABLE_MESSAGE =
  "Le message n'a pas pu être envoyé. Réessayez dans quelques minutes.";
export const CONTACT_RATE_LIMITED_MESSAGE =
  "Trop de messages envoyés. Réessayez dans une heure.";
export const CONTACT_FIX_FIELDS_MESSAGE = "Corrigez les champs signalés.";
export const CONTACT_STALE_TOKEN_MESSAGE =
  "La page est restée ouverte longtemps : vérifiez votre message puis renvoyez-le.";
export const CONTACT_FORM_DOWN_NOTE =
  "Le formulaire est momentanément indisponible. Écrivez-moi via Malt en attendant.";

/**
 * Textes du widget ALTCHA, en français. Le widget reste invisible : ils ne
 * s'affichent pas, mais aucun texte anglais ni lien externe n'entre dans la page.
 */
export const ALTCHA_STRINGS = {
  ariaLinkLabel: "ALTCHA",
  enterCode: "Saisissez le code",
  enterCodeAria:
    "Saisissez le code entendu. Appuyez sur Espace pour écouter l'audio.",
  error: "La vérification a échoué. Réessayez plus tard.",
  expired: "La vérification a expiré. Réessayez.",
  footer: "Protégé par ALTCHA",
  getAudioChallenge: "Écouter un code audio",
  label: "Je ne suis pas un robot",
  loading: "Chargement…",
  reload: "Recharger",
  verify: "Vérifier",
  verificationRequired: "Vérification requise.",
  verified: "Vérifié",
  verifying: "Vérification en cours…",
  waitAlert: "Vérification en cours, patientez.",
};

export type ContactState = {
  status: "idle" | "sent" | "failed";
  /** Valeurs saisies, rendues au formulaire apres un echec ; vides sinon. */
  values: ContactValues;
  errors: Partial<Record<ContactField, string>>;
  formError: string | null;
  /**
   * Jeton renouvele par l'action (l'ancien avait expire) ; `null` : aucun
   * jeton obtenu, formulaire indisponible. Absent : celui du rendu.
   */
  token?: string | null;
};

export const EMPTY_CONTACT_VALUES: ContactValues = {
  name: "",
  email: "",
  subject: "",
  message: "",
};

export const INITIAL_CONTACT_STATE: ContactState = {
  status: "idle",
  values: EMPTY_CONTACT_VALUES,
  errors: {},
  formError: null,
};
