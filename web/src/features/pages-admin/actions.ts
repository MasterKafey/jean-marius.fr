"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { loginUrl, sessionForAction } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import type { LifecycleState } from "@/features/articles/messages";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { applyIntent, blockFormData } from "./blockFormData";
import {
  CONFLICT_MESSAGE,
  editableContent,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  GENERIC_ERROR,
  PAGE_NOT_FOUND_MESSAGE,
  PAGE_SAVED_MESSAGE,
  REVISION_SAVED_MESSAGE,
  UNCHANGED_MESSAGE,
  type PageFormState,
  type SeoField,
} from "./messages";
import { isPageKey, type Block, type PageContent } from "./types";

const LIST_PATH = "/admin/pages";

type Violation = components["schemas"]["Violations"]["violations"][number];
type ApiResult = { error?: unknown; response: Response };

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

/** Version rendue avec la page ; une valeur absente part telle quelle et l'API repond 422. */
function version(data: FormData): number {
  return Number.parseInt(text(data, "version"), 10);
}

function pagePath(key: string): string {
  return isPageKey(key) ? `${LIST_PATH}/${key}` : LIST_PATH;
}

function formState(overrides: Partial<PageFormState>): PageFormState {
  return {
    message: null,
    errors: {},
    blockErrors: {},
    formError: null,
    conflict: false,
    ...overrides,
  };
}

function lifecycleState(overrides: Partial<LifecycleState>): LifecycleState {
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

async function call<T extends ApiResult>(
  request: () => Promise<T>,
  context: string,
): Promise<T | null> {
  try {
    return await request();
  } catch {
    console.error(`${context}: API unreachable`);
    return null;
  }
}

/**
 * Echec commun aux actions : 401 renvoie au login, 403, 404 et 409 ont leur
 * message exact (409 propose « Recharger »). `null` pour un 422, que chaque
 * action range a sa facon.
 */
async function statusFailure(
  status: number,
  path: string,
  context: string,
): Promise<{ formError: string; conflict?: true } | null> {
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(path));
  }
  if (status === 403) {
    return { formError: FORBIDDEN_MESSAGE };
  }
  if (status === 404) {
    return { formError: PAGE_NOT_FOUND_MESSAGE };
  }
  if (status === 409) {
    return { formError: CONFLICT_MESSAGE, conflict: true };
  }
  if (status !== 422) {
    console.error(`${context}: unexpected API response (${status})`);
    return { formError: GENERIC_ERROR };
  }
  return null;
}

/**
 * Range les violations : referencement sous son champ, `blocks[i]…` sous le
 * champ du bloc envoye a cet index (par son id : apres « Monter », l'index a
 * change), le reste dans l'alerte du formulaire.
 */
function placeViolations(
  violations: readonly Violation[],
  blocks: readonly Block[],
): Pick<PageFormState, "errors" | "blockErrors" | "formError"> {
  const errors: Partial<Record<SeoField, string>> = {};
  const blockErrors: Record<string, Record<string, string>> = {};
  const others: string[] = [];
  for (const { field, message } of violations) {
    const match = /^blocks\[(\d+)\](.*)$/.exec(field);
    const block = match ? blocks[Number(match[1])] : undefined;
    if (field === "seoTitle" || field === "description") {
      errors[field] ??= message;
    } else if (match && block) {
      const path = (match[2] ?? "")
        .replace(/\[(\d+)\]/g, ".$1")
        .replace(/^\./, "");
      blockErrors[block.id] ??= {};
      blockErrors[block.id]![path] ??= message;
    } else if (!others.includes(message)) {
      others.push(message);
    }
  }
  const placed =
    Object.keys(errors).length > 0 || Object.keys(blockErrors).length > 0;
  return {
    errors,
    blockErrors,
    formError:
      others.length > 0
        ? others.join(" ")
        : placed
          ? FIX_FIELDS_MESSAGE
          : GENERIC_ERROR,
  };
}

const OUTCOME_MESSAGES: Record<components["schemas"]["EditOutcome"], string> = {
  applied: PAGE_SAVED_MESSAGE,
  revision_saved: REVISION_SAVED_MESSAGE,
  unchanged: UNCHANGED_MESSAGE,
};

/**
 * Enregistre la page depuis l'editeur. Le bouton presse (`intent`) choisit
 * l'operation : « Enregistrer », « Monter », « Descendre », « Supprimer le
 * bloc », « Ajouter un bloc » (nouvel id tire ici, cote serveur). Dans tous
 * les cas, toute la liste des blocs est reconstruite depuis le formulaire et
 * envoyee avec la version rendue : rien de ce qui a ete saisi n'est perdu.
 *
 * Succes : l'editeur repart de la page renvoyee. Echec : il garde le contenu
 * envoye (bloc ajoute ou deplace compris), erreurs sous les champs.
 */
export async function savePage(
  _prev: PageFormState,
  data: FormData,
): Promise<PageFormState> {
  const key = text(data, "key");
  const path = pagePath(key);
  const session = await sessionForAction(path);
  if (session === null || !isPageKey(key)) {
    return formState({ formError: GENERIC_ERROR });
  }

  const parsed = blockFormData(data);
  const content: PageContent = {
    ...parsed,
    blocks: applyIntent(
      parsed.blocks,
      text(data, "intent") || "save",
      text(data, "newBlockType"),
      crypto.randomUUID(),
    ),
  };
  const draft = {
    snapshot: { version: version(data), content, saved: false },
    nonce: crypto.randomUUID(),
  };

  const result = await call(
    () =>
      adminApi(session.token).PUT("/api/admin/pages/{key}", {
        params: { path: { key } },
        body: {
          version: version(data),
          changes: content,
          asRevision: data.get("asRevision") === "on",
        },
      }),
    "savePage",
  );
  if (result === null) {
    return formState({ formError: GENERIC_ERROR, ...draft });
  }
  if (!result.response.ok || result.data === undefined) {
    const failed = await statusFailure(
      result.response.status,
      path,
      "savePage",
    );
    return formState({
      ...(failed ??
        placeViolations(violationsOf(result.error), content.blocks)),
      ...draft,
    });
  }

  revalidatePath(path);
  revalidatePath(LIST_PATH);
  const saved = result.data.page;
  return formState({
    message: OUTCOME_MESSAGES[result.data.outcome],
    snapshot: {
      version: saved.version,
      content: editableContent(saved, session.role),
      saved: true,
    },
    nonce: crypto.randomUUID(),
  });
}

/** Drapeau d'URL lu par l'editeur de la page (`?revision=…`). */
const REVISION_FLAGS = { approve: "validee", reject: "rejetee" } as const;

/**
 * « Valider la révision » / « Rejeter la révision » (Jean seulement), avec la
 * version que la page de revision a rendue. Succes : retour a l'editeur avec
 * un drapeau d'URL ; 403 et 409 ont leur message, jamais de nouvel essai.
 */
export async function decidePageRevision(
  _prev: LifecycleState,
  data: FormData,
): Promise<LifecycleState> {
  const key = text(data, "key");
  const intent = text(data, "intent");
  const path = pagePath(key);
  const session = await sessionForAction(
    isPageKey(key) ? `${path}/revision` : path,
  );
  if (
    session === null ||
    !isPageKey(key) ||
    (intent !== "approve" && intent !== "reject")
  ) {
    return lifecycleState({ formError: GENERIC_ERROR });
  }

  const api = adminApi(session.token);
  const init = { params: { path: { key } }, body: { version: version(data) } };
  const result = await call(
    () =>
      intent === "approve"
        ? api.POST("/api/admin/pages/{key}/revision/approve", init)
        : api.POST("/api/admin/pages/{key}/revision/reject", init),
    "decidePageRevision",
  );
  if (result === null) {
    return lifecycleState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok) {
    const failed = await statusFailure(
      result.response.status,
      `${path}/revision`,
      "decidePageRevision",
    );
    const message =
      failed?.formError ??
      placeViolations(violationsOf(result.error), []).formError;
    return lifecycleState({
      formError: message,
      conflict: failed?.conflict === true,
    });
  }

  revalidatePath(path);
  revalidatePath(LIST_PATH);
  redirect(`${path}?revision=${REVISION_FLAGS[intent]}`);
}
