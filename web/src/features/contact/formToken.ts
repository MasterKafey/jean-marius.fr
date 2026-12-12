import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";

/**
 * Jeton frais du formulaire de contact, lu a chaque rendu (`no-store`) : un
 * jeton fige au build ou en cache serait expire (2 h) et l'envoi ecarte sans
 * le dire. `null` (apres un `console.error`) si l'API ne le donne pas.
 */
export async function getFormToken(): Promise<string | null> {
  try {
    const { data, response } = await publicApi.GET("/api/contact/form-token", {
      cache: "no-store",
      signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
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
