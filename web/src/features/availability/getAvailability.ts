import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";

export type AvailabilityView = components["schemas"]["AvailabilityView"];

/**
 * Disponibilite publique, lue a chaque rendu (`no-store`) : aucune vue perimee
 * ne peut etre servie apres une modification faite directement via l'API.
 * Renvoie `null` (apres un `console.error`) si l'API est injoignable, trop
 * lente (2 s), repond hors 2xx, ou si `API_INTERNAL_URL` n'est pas definie :
 * la page doit rester affichable sans badge.
 */
export async function getAvailability(): Promise<AvailabilityView | null> {
  try {
    const { data, error, response } = await publicApi.GET("/api/availability", {
      cache: "no-store",
      signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
    });
    if (!response.ok || data === undefined) {
      console.error(
        `getAvailability: unexpected API response (${response.status})`,
        error,
      );
      return null;
    }
    return data;
  } catch (cause) {
    console.error("getAvailability: API unreachable", cause);
    return null;
  }
}
