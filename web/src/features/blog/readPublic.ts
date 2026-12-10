import "server-only";

/** Marqueur d'un 404 de l'API : distinct de `null` (API en panne). */
export const NOT_FOUND = "not_found" as const;
export type NotFound = typeof NOT_FOUND;

type Result<T> = {
  data?: T;
  error?: unknown;
  response: Response;
};

/**
 * Lecture publique commune : meme contrat que `getAvailability`. Renvoie les
 * donnees validees, `NOT_FOUND` sur un 404, `null` (apres un `console.error`)
 * pour tout autre echec : reseau, delai, non-2xx, corps de forme inattendue.
 * Ne leve jamais.
 */
export async function readPublic<T>(
  label: string,
  request: () => Promise<Result<T>>,
  isValid: (data: T) => boolean,
): Promise<T | NotFound | null> {
  try {
    const { data, error, response } = await request();
    if (response.status === 404) {
      return NOT_FOUND;
    }
    if (!response.ok || data === undefined || !isValid(data)) {
      console.error(
        `${label}: unexpected API response (${response.status})`,
        error,
      );
      return null;
    }
    return data;
  } catch (cause) {
    console.error(`${label}: API unreachable`, cause);
    return null;
  }
}
