import type { ActionState } from "@/features/articles/messages";
import { fromIso } from "@/features/articles/parisDateTime";
import type { components } from "@/lib/api/schema";

export type MessageStatus =
  components["schemas"]["ContactMessageView"]["status"];

export const STATUSES: readonly MessageStatus[] = [
  "non_lu",
  "lu",
  "traite",
  "indesirable",
];

/** Bouton d'un message indesirable : il repasse en non lu. */
export const NOT_SPAM_ACTION = "Ce n'est pas du spam";
export const NO_SPAM_MESSAGE = "Aucun message indésirable.";
export const SPAM_FILTER = "indesirable";

const STATUS_LABELS: Record<MessageStatus, string> = {
  non_lu: "Non lu",
  lu: "Lu",
  traite: "Traité",
  indesirable: "Indésirable",
};

/** Texte du bouton qui fait passer un message a ce statut. */
export const STATUS_ACTIONS: Record<MessageStatus, string> = {
  non_lu: "Marquer comme non lu",
  lu: "Marquer comme lu",
  traite: "Marquer comme traité",
  indesirable: "Marquer comme indésirable",
};

export const MESSAGE_DELETED_MESSAGE = "Message supprimé.";
export const MESSAGE_NOT_FOUND_MESSAGE = "Ce message n'existe plus.";
export const MESSAGES_READ_ERROR =
  "Impossible de lire les messages, réessayez.";

export function statusLabel(status: MessageStatus): string {
  return STATUS_LABELS[status];
}

/** `2026-12-12T14:05:00+01:00` donne `12/12/2026 à 14:05` (heure de Paris). */
export function formatReceivedAt(iso: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})$/.exec(fromIso(iso));
  return match === null
    ? ""
    : `${match[3]}/${match[2]}/${match[1]} à ${match[4]}`;
}

/** Lien de reponse ; adresse et objet viennent d'un visiteur : toujours encodes. */
export function replyHref(email: string, subject: string): string {
  return `mailto:${encodeURIComponent(email).replace(/%40/g, "@")}?subject=${encodeURIComponent(`Re: ${subject}`)}`;
}

export function unreadLabel(count: number): string {
  return count === 1 ? "1 message non lu" : `${count} messages non lus`;
}

export type StatusState = ActionState<never> & {
  /** Statut renvoye par l'API apres un changement reussi. */
  status?: MessageStatus;
};
export type DeleteState = ActionState<never>;

export const INITIAL_STATE: StatusState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};
