import "server-only";
import { publicApi } from "@/lib/api/client";

/**
 * Budget propre au jeton, plus large que les lectures de page (2 s) : une API
 * lente ou un demarrage a froid ne doit pas desactiver le moyen principal de
 * joindre Jean. Pas de nouvel essai.
 */
export const CONTACT_TOKEN_TIMEOUT_MS = 5000;

/**
 * Age maximal d'un jeton avant l'envoi : l'API l'ecarte sans le dire apres
 * 2 h. Marge de 10 minutes pour le trajet et les horloges.
 */
export const CONTACT_TOKEN_MAX_AGE_MS = 110 * 60 * 1000;

/**
 * Jeton frais du formulaire de contact, lu a chaque rendu (`no-store`) : un
 * jeton fige au build ou en cache serait expire (2 h) et l'envoi ecarte sans
 * le dire. `null` (apres un `console.error`) si l'API ne le donne pas.
 */
export async function getFormToken(): Promise<string | null> {
  try {
    const { data, response } = await publicApi.GET("/api/contact/form-token", {
      cache: "no-store",
      signal: AbortSignal.timeout(CONTACT_TOKEN_TIMEOUT_MS),
    });
    if (!response.ok || typeof data?.token !== "string" || data.token === "") {
      console.error(
        `getFormToken: unexpected API response (${response.status})`,
      );
      return null;
    }
    return data.token;
  } catch {
    console.error("getFormToken: API unreachable");
    return null;
  }
}

/**
 * Le jeton (`<emission>.<signature>`, emission en secondes Unix) est-il trop
 * vieux, ou illisible ? La signature n'est pas verifiee ici : l'API le fait.
 */
export function isStaleToken(token: string, now: number = Date.now()): boolean {
  const match = /^(\d+)\.(.+)$/.exec(token);
  if (match === null) {
    return true;
  }
  const issuedAtMs = Number(match[1]) * 1000;
  return now - issuedAtMs > CONTACT_TOKEN_MAX_AGE_MS;
}

/** Age minimal accepte par l'API : plus jeune, l'envoi est ecarte sans le dire. */
export const CONTACT_TOKEN_MIN_AGE_MS = 3000;

/** Marge pour l'ecart d'horloge entre le front et l'API. */
const CLOCK_SKEW_MARGIN_MS = 200;

/**
 * Attend que le jeton ait l'age minimal de l'API (plus une marge). A utiliser
 * sur un jeton que l'action vient elle-meme de renouveler : un renvoi immediat
 * serait sinon ecarte en 202 et la saisie perdue. Sans effet sur un jeton illisible.
 */
export async function waitUntilTokenIsOldEnough(
  token: string,
  now: number = Date.now(),
): Promise<void> {
  const match = /^(\d+)\./.exec(token);
  if (match === null) {
    return;
  }
  const readyAt =
    Number(match[1]) * 1000 + CONTACT_TOKEN_MIN_AGE_MS + CLOCK_SKEW_MARGIN_MS;
  const delay = Math.max(0, readyAt - now);
  if (delay > 0) {
    await new Promise<void>((resolve) => setTimeout(resolve, delay));
  }
}
