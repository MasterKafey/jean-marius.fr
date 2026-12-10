import "server-only";
import createClient from "openapi-fetch";
import type { paths } from "./schema";

type ApiClient = ReturnType<typeof createClient<paths>>;

function apiBaseUrl(): string {
  const baseUrl = process.env.API_INTERNAL_URL;
  if (!baseUrl) {
    throw new Error(
      "API_INTERNAL_URL is not set: cannot reach the API (expected e.g. http://api:8080).",
    );
  }
  return baseUrl;
}

/**
 * Client sans authentification, pour les routes publiques.
 *
 * Le vrai client n'est construit qu'au premier appel de methode : la variable
 * d'environnement est lue a ce moment-la (et non a l'import) pour ne pas faire
 * echouer `next build`. Si elle manque, l'appel est rejete avec une erreur claire.
 */
export const publicApi = new Proxy({} as ApiClient, {
  get:
    (_target, method) =>
    async (...args: unknown[]) => {
      const client = createClient<paths>({ baseUrl: apiBaseUrl() });
      const call = Reflect.get(client, method) as (
        ...callArgs: unknown[]
      ) => Promise<unknown>;
      return call.apply(client, args);
    },
});

/** Client authentifie (`Authorization: Bearer <token>`), pour les routes admin. */
export function adminApi(token: string): ApiClient {
  return createClient<paths>({
    baseUrl: apiBaseUrl(),
    headers: { Authorization: `Bearer ${token}` },
  });
}
