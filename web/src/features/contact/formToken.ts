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
