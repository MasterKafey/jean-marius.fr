import "server-only";
import { redirect } from "next/navigation";
import { loginUrl } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import {
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  GENERIC_ERROR,
  REVISION_PENDING_MESSAGE,
  type ActionState,
} from "@/features/articles/messages";
import type { components } from "@/lib/api/schema";

/**
 * Briques communes des actions serveur de l'admin : articles, etudes de cas,
 * pages et avis.
 */

export type Violation =
  components["schemas"]["Violations"]["violations"][number];
export type ApiResult = { error?: unknown; response: Response };

/** Champ de formulaire lu en texte ; absent ou fichier : chaine vide. */
export function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

/** Version rendue avec la page ; une valeur absente part telle quelle et l'API repond 422. */
export function version(data: FormData): number {
  return Number.parseInt(text(data, "version"), 10);
}

export function violationsOf(error: unknown): Violation[] {
  const list = (error as { violations?: unknown } | undefined)?.violations;
  return Array.isArray(list) ? (list as Violation[]) : [];
}

/** Garde de type : le champ fait partie de cette liste. */
export function fieldIn<F extends string>(
  fields: readonly F[],
): (field: string) => field is F {
  return (field: string): field is F =>
    (fields as readonly string[]).includes(field);
}

/** Appel API sans exception : `null` si l'API est injoignable (journalise). */
export async function call<T extends ApiResult>(
  context: string,
  request: () => Promise<T>,
): Promise<T | null> {
  try {
    return await request();
  } catch {
    console.error(`${context}: API unreachable`);
    return null;
  }
}

export function actionState<F extends string>(
  overrides: Partial<ActionState<F>> = {},
): ActionState<F> {
  return {
    message: null,
    errors: {},
    formError: null,
    conflict: false,
    ...overrides,
  };
}

/** Code d'erreur stable d'un corps `{"error": …}`. */
function errorCode(error: unknown): unknown {
  return (error as { error?: unknown } | undefined)?.error;
}

/**
 * Echec hors 422 : 401 renvoie au login (jamais de nouvel essai), 403, 404 et
 * 409 ont leur message (409 propose « Recharger » ; une revision deja en
 * attente a le sien), tout autre statut est une erreur generique journalisee.
 * `null` pour un 422, que chaque action range a sa facon.
 */
export async function statusFailure(
  result: ApiResult,
  options: {
    context: string;
    /** Page ou revenir apres le login. */
    path: string | null;
    notFound: string;
  },
): Promise<{ formError: string; conflict?: true } | null> {
  const { status } = result.response;
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(options.path));
  }
  if (status === 403) {
    return { formError: FORBIDDEN_MESSAGE };
  }
  if (status === 404) {
    return { formError: options.notFound };
  }
  if (status === 409) {
    if (errorCode(result.error) === "revision_pending") {
      return { formError: REVISION_PENDING_MESSAGE, conflict: true };
    }
    return { formError: CONFLICT_MESSAGE, conflict: true };
  }
  if (status !== 422) {
    console.error(`${options.context}: unexpected API response (${status})`);
    return { formError: GENERIC_ERROR };
  }
  return null;
}

/**
 * Traduit un echec de l'API (voir statusFailure) ; un 422 range chaque
 * violation sous son champ (`isField`, a la cle `fieldKey`) et le reste dans
 * l'alerte. S'il n'y a que des erreurs de champ, l'alerte resume « Corrigez
 * les champs signalés. ».
 */
export async function failureState<F extends string>(
  result: ApiResult,
  options: {
    context: string;
    /** Page ou revenir apres le login. */
    path: string | null;
    notFound: string;
    isField: (field: string) => field is F;
    /** Cle d'erreur du formulaire pour un chemin de l'API (par defaut : le chemin). */
    fieldKey?: (field: F) => F;
  },
): Promise<ActionState<F>> {
  const failed = await statusFailure(result, options);
  if (failed !== null) {
    return actionState(failed);
  }
  const errors: Partial<Record<F, string>> = {};
  const others: string[] = [];
  for (const { field, message } of violationsOf(result.error)) {
    if (options.isField(field)) {
      errors[options.fieldKey?.(field) ?? field] ??= message;
    } else if (!others.includes(message)) {
      others.push(message);
    }
  }
  const hasFieldErrors = Object.keys(errors).length > 0;
  return actionState({
    errors,
    formError:
      others.length > 0
        ? others.join(" ")
        : hasFieldErrors
          ? FIX_FIELDS_MESSAGE
          : GENERIC_ERROR,
  });
}
