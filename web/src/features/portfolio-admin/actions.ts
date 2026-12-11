"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { loginUrl, sessionForAction } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import {
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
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
type Violation = Schemas["Violations"]["violations"][number];
type ApiResult = { error?: unknown; response: Response };

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

/** Version rendue avec la page ; une valeur absente part telle quelle et l'API repond 422. */
function version(data: FormData): number {
  return Number.parseInt(text(data, "version"), 10);
}

function state(overrides: Partial<CaseStudyFormState>): CaseStudyFormState {
  return {
    message: null,
    errors: {},
    formError: null,
    conflict: false,
    ...overrides,
  };
}

function violationsOf(error: unknown): Violation[] {
  const list = (error as { violations?: unknown } | undefined)?.violations;
  return Array.isArray(list) ? (list as Violation[]) : [];
}

/** Chemins de violation affiches sous un champ du formulaire ; le reste va dans l'alerte. */
const LIST_ITEM_FIELD = /^(?:figures|links)\[\d+\]\.\w+$/;
const STACK_ITEM = /^stack\[\d+\]$/;

function isFormField(field: string): boolean {
  return (
    Object.prototype.hasOwnProperty.call(CASE_STUDY_LABELS, field) ||
    LIST_ITEM_FIELD.test(field) ||
    STACK_ITEM.test(field)
  );
}

/**
 * Traduit un echec : 401 renvoie au login, 403, 404 et 409 ont leur message
 * exact, 422 range chaque violation sous son champ, le reste dans l'alerte.
 * Les indices de l'API portent sur les listes envoyees (groupes vides
 * retires) : `kept` les ramene au groupe du formulaire dont l'element vient.
 * Jamais de nouvel essai.
 */
async function failure(
  result: ApiResult,
  path: string,
  kept: KeptIndexes,
): Promise<CaseStudyFormState> {
  const { status } = result.response;
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(path));
  }
  if (status === 403) {
    return state({ formError: FORBIDDEN_MESSAGE });
  }
  if (status === 404) {
    return state({ formError: NOT_FOUND_MESSAGE });
  }
  if (status === 409) {
    return state({ formError: CONFLICT_MESSAGE, conflict: true });
  }
  if (status === 422) {
    const errors: Record<string, string> = {};
    const others: string[] = [];
    for (const { field, message } of violationsOf(result.error)) {
      if (isFormField(field)) {
        errors[formFieldPath(field, kept)] ??= message;
      } else if (!others.includes(message)) {
        others.push(message);
      }
    }
    const hasFieldErrors = Object.keys(errors).length > 0;
    return state({
      errors,
      formError:
        others.length > 0
          ? others.join(" ")
          : hasFieldErrors
            ? FIX_FIELDS_MESSAGE
            : GENERIC_ERROR,
    });
  }
  console.error(`saveCaseStudy: unexpected API response (${status})`);
  return state({ formError: GENERIC_ERROR });
}

async function call<T extends ApiResult>(
  request: () => Promise<T>,
): Promise<T | null> {
  try {
    return await request();
  } catch {
    console.error("saveCaseStudy: API unreachable");
    return null;
  }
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
    const result = await call(() =>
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

  const result = await call(() =>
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
