/** Resultat d'une action sur une categorie. */
export type CategoryResult = {
  ok: boolean;
  /** Succes, annonce poliment (`role="status"`). */
  message: string | null;
  /** Erreur du champ « Nom » (creation ou renommage). */
  fieldError: string | null;
  /** Erreur hors champ, dans `role="alert"` (403, 404, refus de suppression, panne). */
  formError: string | null;
};

export const CATEGORY_CREATED = "Catégorie créée.";
export const CATEGORY_RENAMED = "Catégorie renommée.";
export const CATEGORY_DELETED = "Catégorie supprimée.";
export const CATEGORY_NOT_FOUND = "Cette catégorie n'existe plus.";
