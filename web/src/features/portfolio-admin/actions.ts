"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import {
  actionState,
  call,
  failureState,
  text,
  version,
  type ApiResult,
} from "@/features/admin/serverActions";
import { sessionForAction } from "@/features/auth/requireSession";
import {
  GENERIC_ERROR,
  REVISION_SAVED_MESSAGE,
  UNCHANGED_MESSAGE,
} from "@/features/articles/messages";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { UUID } from "@/lib/uuid";
import {
  CASE_STUDY_LABELS,
  caseStudyFormData,
  caseStudyValues,
  formFieldPath,
  type KeptIndexes,
} from "./fields";
import { CASE_STUDY_SAVED_MESSAGE, type CaseStudyFormState } from "./messages";

const LIST_PATH = "/admin/realisations";
const NEW_PATH = "/admin/realisations/nouveau";
const NOT_FOUND_MESSAGE = "Cette étude de cas n'existe plus.";

type Schemas = components["schemas"];

function state(overrides: Partial<CaseStudyFormState>): CaseStudyFormState {
  return { ...actionState<string>(), ...overrides };
}

/** Chemins de violation affiches sous un champ du formulaire ; le reste va dans l'alerte. */
const LIST_ITEM_FIELD = /^(?:figures|links)\[\d+\]\.\w+$/;
const STACK_ITEM = /^stack\[\d+\]$/;

function isFormField(field: string): field is string {
  return (
    Object.prototype.hasOwnProperty.call(CASE_STUDY_LABELS, field) ||
    LIST_ITEM_FIELD.test(field) ||
    STACK_ITEM.test(field)
  );
}

/**
 * Traduit un echec (voir failureState). Les indices de l'API portent sur les
 * listes envoyees (groupes vides retires) : `kept` les ramene au groupe du
 * formulaire dont l'element vient. Jamais de nouvel essai.
 */
async function failure(
  result: ApiResult,
  path: string,
  kept: KeptIndexes,
): Promise<CaseStudyFormState> {
  return failureState(result, {
    context: "saveCaseStudy",
    path,
    notFound: NOT_FOUND_MESSAGE,
    isField: isFormField,
    fieldKey: (field) => formFieldPath(field, kept),
  });
}

const OUTCOME_MESSAGES: Record<Schemas["EditOutcome"], string> = {
  applied: CASE_STUDY_SAVED_MESSAGE,
  revision_saved: REVISION_SAVED_MESSAGE,
  unchanged: UNCHANGED_MESSAGE,
};

/**
 * Cree un brouillon (sans `id`) ou enregistre une etude de cas existante avec
 * la version rendue, contenu complet (chiffres, stack et liens compris). Apres
 * une creation, on ouvre l'etude ; apres un enregistrement, le formulaire
 * repart de l'etude renvoyee.
 */
export async function saveCaseStudy(
  _prev: CaseStudyFormState,
  data: FormData,
): Promise<CaseStudyFormState> {
  const id = text(data, "id");
  const isNew = id === "";
  const path = isNew
    ? NEW_PATH
    : UUID.test(id)
      ? `${LIST_PATH}/${id}`
      : LIST_PATH;
  const session = await sessionForAction(path);
  if (session === null || (!isNew && !UUID.test(id))) {
    return state({ formError: GENERIC_ERROR });
  }

  // Une valeur de chiffre qui n'est pas un nombre part telle quelle : l'API
  // repond « Valeur invalide. » sous le champ.
  const parsed = caseStudyFormData(data);
  const content = parsed.content as Schemas["CaseStudyContentInput"];
  const { kept } = parsed;
  const api = adminApi(session.token);

  if (isNew) {
    // Slug vide : l'API le deduit du titre.
    const { slug, ...rest } = content;
    const body = slug.trim() === "" ? rest : content;
    const result = await call("saveCaseStudy", () =>
      api.POST("/api/admin/case-studies", {
        body: body as Schemas["CaseStudyContentInput"],
      }),
    );
    if (result === null) {
      return state({ formError: GENERIC_ERROR });
    }
    if (!result.response.ok || result.data === undefined) {
      return failure(result, path, kept);
    }
    revalidatePath(LIST_PATH);
    redirect(`${LIST_PATH}/${result.data.id}?cree=1`);
  }

  const result = await call("saveCaseStudy", () =>
    api.PUT("/api/admin/case-studies/{id}", {
      params: { path: { id } },
      body: {
        version: version(data),
        changes: content,
        asRevision: data.get("asRevision") === "on",
      },
    }),
  );
  if (result === null) {
    return state({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok || result.data === undefined) {
    return failure(result, path, kept);
  }
  revalidatePath(path);
  revalidatePath(LIST_PATH);
  const saved = result.data.caseStudy;
  return state({
    message: OUTCOME_MESSAGES[result.data.outcome],
    caseStudy: {
      version: saved.version,
      status: saved.status,
      values: caseStudyValues(saved, session.role),
    },
  });
}
