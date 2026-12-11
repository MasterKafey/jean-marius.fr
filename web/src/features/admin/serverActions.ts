import "server-only";
import { redirect } from "next/navigation";
import { loginUrl } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import {
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  GENERIC_ERROR,
  type ActionState,
} from "@/features/articles/messages";
import type { components } from "@/lib/api/schema";

/**
 * Briques communes des actions serveur de l'admin (premier usage : les avis ;
 * les actions des articles, des etudes de cas et des pages en gardent chacune
 * une copie, a migrer).
 */

type Violation = components["schemas"]["Violations"]["violations"][number];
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

/**
 * Traduit un echec de l'API : 401 renvoie au login (jamais de nouvel essai),
 * 403, 404 et 409 ont leur message, 422 range chaque violation sous son champ
 * (`isField`) et le reste dans l'alerte, tout autre statut est une erreur
 * generique journalisee.
 */
export async function failureState<F extends string>(
  result: ApiResult,
  options: {
    context: string;
    /** Page ou revenir apres le login. */
    path: string;
    notFound: string;
    isField: (field: string) => field is F;
  },
): Promise<ActionState<F>> {
  const { status } = result.response;
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(options.path));
  }
  if (status === 403) {
    return actionState({ formError: FORBIDDEN_MESSAGE });
  }
  if (status === 404) {
    return actionState({ formError: options.notFound });
  }
  if (status === 409) {
    return actionState({ formError: CONFLICT_MESSAGE, conflict: true });
  }
  if (status === 422) {
    const errors: Partial<Record<F, string>> = {};
    const others: string[] = [];
    for (const { field, message } of violationsOf(result.error)) {
      if (options.isField(field)) {
        errors[field] ??= message;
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
  console.error(`${options.context}: unexpected API response (${status})`);
  return actionState({ formError: GENERIC_ERROR });
}
