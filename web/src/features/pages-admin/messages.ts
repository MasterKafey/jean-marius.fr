/** Textes et etats partages par les actions serveur et l'editeur des pages. */

import type { Role } from "@/features/articles/lifecycle";
import type { PageAdminView, PageContent } from "./types";

export {
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  GENERIC_ERROR,
  REVISION_APPROVED_MESSAGE,
  REVISION_REJECTED_MESSAGE,
  REVISION_SAVED_MESSAGE,
  UNCHANGED_MESSAGE,
} from "@/features/articles/messages";

export const PAGE_SAVED_MESSAGE = "Page enregistrée.";
export const PAGE_NOT_FOUND_MESSAGE = "Cette page n'existe pas.";

export type SeoField = "seoTitle" | "description";

/**
 * Contenu que l'editeur affiche, avec la version de la meme lecture : celui
 * de la page, celui renvoye par un enregistrement reussi (`saved`), ou le
 * contenu refuse (`saved: false`), garde pour que la saisie ne soit pas perdue
 * et que les erreurs s'affichent sous les bons champs.
 */
export type PageSnapshot = {
  version: number;
  content: PageContent;
  saved: boolean;
};

export type PageFormState = {
  message: string | null;
  /** Violations du referencement. */
  errors: Partial<Record<SeoField, string>>;
  /** Violations des blocs : id du bloc → chemin du champ (`items.0.title`) → message. */
  blockErrors: Record<string, Record<string, string>>;
  formError: string | null;
  conflict: boolean;
  snapshot?: PageSnapshot;
  /** Change a chaque reponse portant un instantane : l'editeur repart de lui. */
  nonce?: string;
};

export const INITIAL_PAGE_FORM_STATE: PageFormState = {
  message: null,
  errors: {},
  blockErrors: {},
  formError: null,
  conflict: false,
};

/**
 * Contenu a editer. L'agent modifie la revision en attente (l'API part
 * d'elle) ; Jean modifie le contenu en ligne, comme pour les articles.
 */
export function editableContent(page: PageAdminView, role: Role): PageContent {
  return role === "agent" && page.pendingRevision !== null
    ? page.pendingRevision.content
    : page.content;
}
