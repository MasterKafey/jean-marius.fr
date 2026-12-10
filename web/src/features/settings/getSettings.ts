import "server-only";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";

/**
 * Reglages actuels, lus frais (`no-store`) et bornes dans le temps. Un echec
 * renvoie `null` : la page affiche une alerte plutot qu'une case pre-cochee
 * au hasard, qui ecraserait le vrai reglage a l'enregistrement.
 */
export async function getSettings(
  token: string,
): Promise<components["schemas"]["SettingsView"] | null> {
  try {
    const { data, response } = await adminApi(token).GET(
      "/api/admin/settings",
      { cache: "no-store", signal: AbortSignal.timeout(API_READ_TIMEOUT_MS) },
    );
    if (response.ok && data !== undefined) {
      return data;
    }
    console.error(`getSettings: unexpected API response (${response.status})`);
    return null;
  } catch (cause) {
    console.error("getSettings: API unreachable", cause);
    return null;
  }
}
