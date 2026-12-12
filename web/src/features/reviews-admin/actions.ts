"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import {
  actionState,
  call,
  failureState,
  text,
  version,
} from "@/features/admin/serverActions";
import { GENERIC_ERROR } from "@/features/articles/messages";
import { sessionForAction } from "@/features/auth/requireSession";
import { adminApi } from "@/lib/api/client";
import { UUID } from "@/lib/uuid";
import { reviewContent, toReviewValues } from "./fields";
import {
  REVIEW_FIELDS,
  REVIEW_NOT_FOUND_MESSAGE,
  REVIEW_SAVED_MESSAGE,
  REVIEW_SELECTED_MESSAGE,
  REVIEW_UNSELECTED_MESSAGE,
  type DeleteState,
  type ReviewField,
  type ReviewFormState,
  type SelectionState,
} from "./messages";

const LIST_PATH = "/admin/avis";
const NEW_PATH = "/admin/avis/nouveau";

function isReviewField(field: string): field is ReviewField {
  return (REVIEW_FIELDS as readonly string[]).includes(field);
}

/** Aucun champ de formulaire : toute violation va dans l'alerte. */
function isNever(field: string): field is never {
  return field === "";
}

function itemPath(id: string): string {
  return UUID.test(id) ? `${LIST_PATH}/${id}` : LIST_PATH;
}

/**
 * Cree un avis (sans `id`) ou enregistre un avis existant avec la version
 * rendue, contenu complet. Apres une creation, on ouvre l'avis ; apres un
 * enregistrement, le formulaire repart de l'avis renvoye. Un 403 (l'agent
 * touche au texte, a l'auteur ou au role d'un avis affiche) est traduit tel
 * quel : l'API tranche.
 */
export async function saveReview(
  _prev: ReviewFormState,
  data: FormData,
): Promise<ReviewFormState> {
  const id = text(data, "id");
  const isNew = id === "";
  const path = isNew ? NEW_PATH : itemPath(id);
  const session = await sessionForAction(path);
  if (session === null || (!isNew && !UUID.test(id))) {
    return actionState({ formError: GENERIC_ERROR });
  }

  const content = reviewContent(data);
  const api = adminApi(session.token);
  const failure = (result: Parameters<typeof failureState>[0]) =>
    failureState(result, {
      context: "saveReview",
      path,
      notFound: REVIEW_NOT_FOUND_MESSAGE,
      isField: isReviewField,
    });

  if (isNew) {
    const result = await call("saveReview", () =>
      api.POST("/api/admin/reviews", { body: content }),
    );
    if (result === null) {
      return actionState({ formError: GENERIC_ERROR });
    }
    if (!result.response.ok || result.data === undefined) {
      return failure(result);
    }
    revalidatePath(LIST_PATH);
    redirect(`${LIST_PATH}/${result.data.id}?cree=1`);
  }

  const result = await call("saveReview", () =>
    api.PUT("/api/admin/reviews/{id}", {
      params: { path: { id } },
      body: { version: version(data), changes: content },
    }),
  );
  if (result === null) {
    return actionState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok || result.data === undefined) {
    return failure(result);
  }
  revalidatePath(path);
  revalidatePath(LIST_PATH);
  const saved = result.data;
  return {
    ...actionState<ReviewField>({ message: REVIEW_SAVED_MESSAGE }),
    review: {
      version: saved.version,
      selected: saved.selected,
      values: toReviewValues(saved.content),
    },
  };
}

/**
 * Affiche un avis sur le site (`select`, Jean seul : l'agent recoit 403) ou le
 * retire (`unselect`, les deux roles). Renvoie la version de l'API : une
 * selection monte la version, un enregistrement ulterieur doit la connaitre.
 */
export async function setSelection(
  _prev: SelectionState,
  data: FormData,
): Promise<SelectionState> {
  const id = text(data, "id");
  const intent = text(data, "intent");
  const path = itemPath(id);
  const session = await sessionForAction(path);
  if (
    session === null ||
    !UUID.test(id) ||
    (intent !== "select" && intent !== "unselect")
  ) {
    return actionState({ formError: GENERIC_ERROR });
  }

  const api = adminApi(session.token);
  // La version rendue part avec la demande : Jean affiche exactement l'avis
  // qu'il a lu (409 si l'agent l'a modifie depuis).
  const init = { params: { path: { id } }, body: { version: version(data) } };
  const result = await call("setSelection", () =>
    intent === "select"
      ? api.POST("/api/admin/reviews/{id}/select", init)
      : api.POST("/api/admin/reviews/{id}/unselect", init),
  );
  if (result === null) {
    return actionState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok || result.data === undefined) {
    return failureState(result, {
      context: "setSelection",
      path,
      notFound: REVIEW_NOT_FOUND_MESSAGE,
      isField: isNever,
    });
  }
  revalidatePath(path);
  revalidatePath(LIST_PATH);
  return {
    ...actionState<never>({
      message:
        intent === "select"
          ? REVIEW_SELECTED_MESSAGE
          : REVIEW_UNSELECTED_MESSAGE,
    }),
    review: { version: result.data.version, selected: result.data.selected },
  };
}

/** Supprime un avis (Jean seul : l'agent recoit 403), puis revient a la liste. */
export async function deleteReview(
  _prev: DeleteState,
  data: FormData,
): Promise<DeleteState> {
  const id = text(data, "id");
  const path = itemPath(id);
  const session = await sessionForAction(path);
  if (session === null || !UUID.test(id)) {
    return actionState({ formError: GENERIC_ERROR });
  }

  const result = await call("deleteReview", () =>
    adminApi(session.token).DELETE("/api/admin/reviews/{id}", {
      params: { path: { id } },
    }),
  );
  if (result === null) {
    return actionState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok) {
    return failureState(result, {
      context: "deleteReview",
      path,
      notFound: REVIEW_NOT_FOUND_MESSAGE,
      isField: isNever,
    });
  }
  revalidatePath(LIST_PATH);
  redirect(`${LIST_PATH}?supprime=1`);
}
