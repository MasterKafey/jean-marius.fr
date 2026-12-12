/** Textes et etats partages par les actions serveur et les formulaires des articles. */

import type { ArticleFormValues } from "./formValues";
import type { ArticleStatus } from "./statusLabel";

export const CONFLICT_MESSAGE =
  "Le contenu a été modifié entre-temps. Rechargez la page.";
export const FORBIDDEN_MESSAGE = "Action réservée au compte de Jean.";
export const REVISION_PENDING_MESSAGE =
  "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord.";
export const GENERIC_ERROR = "Erreur serveur, réessayez.";
export const NOT_FOUND_MESSAGE = "Cet article n'existe plus.";
export const INVALID_DATE = "Date invalide.";

export const SAVED_MESSAGE = "Article enregistré.";
export const REVISION_SAVED_MESSAGE =
  "Modification enregistrée comme révision : Jean doit la valider.";
export const UNCHANGED_MESSAGE = "Aucune modification.";
export const DELETED_MESSAGE = "Article supprimé.";
export const REVISION_APPROVED_MESSAGE = "Révision validée.";
export const REVISION_REJECTED_MESSAGE = "Révision rejetée.";
export const FIX_FIELDS_MESSAGE = "Corrigez les champs signalés.";
export const UNSAVED_CHANGES_MESSAGE =
  "Enregistrez vos modifications avant de publier.";

export const ARTICLE_FIELDS = [
  "title",
  "seoTitle",
  "slug",
  "description",
  "categoryId",
  "coverMediaId",
  "coverAlt",
  "body",
] as const;
export type ArticleField = (typeof ARTICLE_FIELDS)[number];

/** Resultat d'une action : message de succes, erreurs par champ, alerte du formulaire. */
export type ActionState<Field extends string> = {
  message: string | null;
  errors: Partial<Record<Field, string>>;
  /** Erreur non rattachee a un champ du formulaire (409, 403, 5xx, violation hors formulaire). */
  formError: string | null;
  /** 409 : l'alerte propose « Recharger », jamais de nouvel essai automatique. */
  conflict: boolean;
};

/**
 * Etat d'un article tel qu'une meme lecture l'a donne : la version et les
 * valeurs du formulaire viennent toujours ensemble, jamais de sources
 * differentes (sinon un enregistrement ecraserait un changement concurrent).
 */
export type ArticleSnapshot = {
  version: number;
  status: ArticleStatus;
  values: ArticleFormValues;
};

export type ArticleFormState = ActionState<ArticleField> & {
  /** Article renvoye par l'enregistrement reussi : le formulaire repart de lui. */
  article?: ArticleSnapshot;
};
export type LifecycleState = ActionState<"publishedAt">;

export const INITIAL_FORM_STATE: ArticleFormState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};

export const INITIAL_LIFECYCLE_STATE: LifecycleState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};

export type CoverUploadResult =
  { media: { id: string; url: string } } | { error: string };
