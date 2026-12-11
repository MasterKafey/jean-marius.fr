/** Textes et etats partages par les actions serveur et les formulaires des avis. */

import type { ActionState } from "@/features/articles/messages";
import type { ReviewFormValues } from "./fields";

export const REVIEW_SAVED_MESSAGE = "Avis enregistré.";
export const REVIEW_DELETED_MESSAGE = "Avis supprimé.";
export const REVIEW_SELECTED_MESSAGE = "Avis affiché sur le site.";
export const REVIEW_UNSELECTED_MESSAGE = "Avis retiré du site.";
export const REVIEW_NOT_FOUND_MESSAGE = "Cet avis n'existe plus.";

/** Champs de l'avis, aux chemins de violation de l'API. */
export const REVIEW_FIELDS = [
  "text",
  "author",
  "authorRole",
  "source",
  "sourceUrl",
  "rating",
  "receivedOn",
] as const;
export type ReviewField = (typeof REVIEW_FIELDS)[number];

/** Avis tel qu'une meme lecture l'a donne : version, etat et valeurs vont ensemble. */
export type ReviewSnapshot = {
  version: number;
  selected: boolean;
  values: ReviewFormValues;
};

export type ReviewFormState = ActionState<ReviewField> & {
  /** Avis renvoye par l'enregistrement reussi : le formulaire repart de lui. */
  review?: ReviewSnapshot;
};

export const INITIAL_REVIEW_FORM_STATE: ReviewFormState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};

export type SelectionState = ActionState<never> & {
  /** Version et etat renvoyes par l'API apres une selection reussie. */
  review?: { version: number; selected: boolean };
};

export const INITIAL_SELECTION_STATE: SelectionState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};

export type DeleteState = ActionState<never>;

export const INITIAL_DELETE_STATE: DeleteState = INITIAL_SELECTION_STATE;
