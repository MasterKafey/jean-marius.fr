import "server-only";
import { publicApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

export type AvailabilityView = components["schemas"]["AvailabilityView"];

/**
 * Disponibilite publique, mise en cache 60 s par Next et invalidable par tag.
 * Renvoie `null` (apres un `console.error`) si l'API est injoignable, repond
 * hors 2xx, ou si `API_INTERNAL_URL` n'est pas definie : la page doit rester
 * affichable sans badge.
 */
export async function getAvailability(): Promise<AvailabilityView | null> {
  try {
    const { data, error, response } = await publicApi.GET("/api/availability", {
      next: { revalidate: 60, tags: ["availability"] },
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
