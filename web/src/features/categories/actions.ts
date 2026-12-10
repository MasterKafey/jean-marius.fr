"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { FORBIDDEN_MESSAGE, GENERIC_ERROR } from "@/features/articles/messages";
import { loginUrl, sessionForAction } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import {
  CATEGORY_CREATED,
  CATEGORY_DELETED,
  CATEGORY_NOT_FOUND,
  CATEGORY_RENAMED,
  type CategoryResult,
} from "./messages";

const PATH = "/admin/categories";
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

type Violation = components["schemas"]["Violations"]["violations"][number];
type ApiResult = { error?: unknown; response: Response };

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

function result(overrides: Partial<CategoryResult>): CategoryResult {
  return {
    ok: false,
    message: null,
    fieldError: null,
    formError: null,
    ...overrides,
  };
}

const GENERIC = result({ formError: GENERIC_ERROR });

/**
 * Appelle l'API une seule fois (jamais de nouvel essai) et traduit la
 * reponse : 401 renvoie au login, 403/404 ont leur message, 422 va sous le
 * champ « Nom » (violation `name`, sauf pour la suppression) ou dans l'alerte.
 */
async function run(
  context: string,
  request: (api: ReturnType<typeof adminApi>) => Promise<ApiResult>,
  success: string,
  nameField: boolean,
): Promise<CategoryResult> {
  const session = await sessionForAction(PATH);
  if (session === null) {
    return GENERIC;
  }

  let response: ApiResult;
  try {
    response = await request(adminApi(session.token));
  } catch {
    console.error(`${context}: API unreachable`);
    return GENERIC;
  }

  const { status } = response.response;
  if (response.response.ok) {
    revalidatePath(PATH);
    return result({ ok: true, message: success });
  }
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(PATH));
  }
  if (status === 403) {
    return result({ formError: FORBIDDEN_MESSAGE });
  }
  if (status === 404) {
    return result({ formError: CATEGORY_NOT_FOUND });
  }
  if (status === 422) {
    const list = (response.error as { violations?: Violation[] } | undefined)
      ?.violations;
    const violations = Array.isArray(list) ? list : [];
    const field = nameField
      ? violations.find((violation) => violation.field === "name")
      : undefined;
    const others = [
      ...new Set(
        violations
          .filter((violation) => violation !== field)
          .map((violation) => violation.message),
      ),
    ];
    if (field !== undefined || others.length > 0) {
      return result({
        fieldError: field?.message ?? null,
        formError: others.length > 0 ? others.join(" ") : null,
      });
    }
  }
  console.error(`${context}: unexpected API response (${status})`);
  return GENERIC;
}

/** Cree une categorie (Jean ou l'agent). */
export async function createCategory(data: FormData): Promise<CategoryResult> {
  const name = text(data, "name");
  return run(
    "createCategory",
    (api) => api.POST("/api/admin/categories", { body: { name } }),
    CATEGORY_CREATED,
    true,
  );
}

/** Renomme une categorie (Jean seulement ; l'API repond 403 a l'agent). */
export async function renameCategory(data: FormData): Promise<CategoryResult> {
  const id = text(data, "id");
  const name = text(data, "name");
  if (!UUID.test(id)) {
    return GENERIC;
  }
  return run(
    "renameCategory",
    (api) =>
      api.PUT("/api/admin/categories/{id}", {
        params: { path: { id } },
        body: { name },
      }),
    CATEGORY_RENAMED,
    true,
  );
}

/** Supprime une categorie vide (Jean seulement). */
export async function deleteCategory(data: FormData): Promise<CategoryResult> {
  const id = text(data, "id");
  if (!UUID.test(id)) {
    return GENERIC;
  }
  return run(
    "deleteCategory",
    (api) =>
      api.DELETE("/api/admin/categories/{id}", { params: { path: { id } } }),
    CATEGORY_DELETED,
    false,
  );
}
