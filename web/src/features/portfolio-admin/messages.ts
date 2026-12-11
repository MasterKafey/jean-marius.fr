/** Textes et etats partages par les actions serveur et le formulaire des etudes de cas. */

import type { ActionState } from "@/features/articles/messages";
import type { ArticleStatus } from "@/features/articles/statusLabel";
import type { CaseStudyFormValues } from "./fields";

export const CASE_STUDY_SAVED_MESSAGE = "Étude de cas enregistrée.";
export const CASE_STUDY_DELETED_MESSAGE = "Étude de cas supprimée.";

/**
 * Etat d'une etude de cas tel qu'une meme lecture l'a donne : version et
 * valeurs du formulaire viennent ensemble, comme pour les articles.
 */
export type CaseStudySnapshot = {
  version: number;
  status: ArticleStatus;
  values: CaseStudyFormValues;
};

/**
 * Erreurs rangees par chemin de violation de l'API : `title`,
 * `figures[1].value`, `links[0].href`, `stack[2]`…
 */
export type CaseStudyFormState = ActionState<string> & {
  /** Etude renvoyee par l'enregistrement reussi : le formulaire repart d'elle. */
  caseStudy?: CaseStudySnapshot;
};

export const INITIAL_CASE_STUDY_STATE: CaseStudyFormState = {
  message: null,
  errors: {},
  formError: null,
  conflict: false,
};
