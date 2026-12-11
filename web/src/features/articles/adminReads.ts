import "server-only";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { ArticleStatus } from "./statusLabel";

type Schemas = components["schemas"];
type ReadInit = { cache: RequestCache; signal: AbortSignal };

/**
 * Lectures de l'admin, toujours fraiches (`no-store`) et bornees dans le temps.
 * Un echec (reseau, delai, 5xx) est journalise et renvoie `null` : la page
 * affiche alors une alerte plutot qu'un formulaire perime.
 */
export async function read<T>(
  context: string,
  request: (init: ReadInit) => Promise<{ data?: T; response: Response }>,
): Promise<{ data: T } | { status: number } | null> {
  try {
    const { data, response } = await request({
      cache: "no-store",
      signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
    });
    if (response.ok && data !== undefined) {
      return { data };
    }
    if (response.status !== 404) {
      console.error(`${context}: unexpected API response (${response.status})`);
    }
    return { status: response.status };
  } catch (cause) {
    console.error(`${context}: API unreachable`, cause);
    return null;
  }
}

export async function listAdminArticles(
  token: string,
  status: ArticleStatus | undefined,
): Promise<Schemas["ArticleAdminSummary"][] | null> {
  const result = await read("listAdminArticles", (init) =>
    adminApi(token).GET("/api/admin/articles", {
      ...init,
      params: { query: status === undefined ? {} : { status } },
    }),
  );
  return result !== null && "data" in result ? result.data : null;
}

export async function getAdminArticle(
  token: string,
  id: string,
): Promise<Schemas["ArticleAdminView"] | "not_found" | null> {
  const result = await read("getAdminArticle", (init) =>
    adminApi(token).GET("/api/admin/articles/{id}", {
      ...init,
      params: { path: { id } },
    }),
  );
  if (result === null) {
    return null;
  }
  if ("data" in result) {
    return result.data;
  }
  return result.status === 404 ? "not_found" : null;
}

export async function listAdminCategories(
  token: string,
): Promise<Schemas["CategoryView"][] | null> {
  const result = await read("listAdminCategories", (init) =>
    adminApi(token).GET("/api/admin/categories", init),
  );
  return result !== null && "data" in result ? result.data : null;
}

/**
 * Reglage « L'agent peut publier directement ». En cas d'echec, `false` :
 * on cache « Publier » a l'agent (l'API tranche de toute facon).
 */
export async function getAgentCanPublish(token: string): Promise<boolean> {
  const result = await read("getAgentCanPublish", (init) =>
    adminApi(token).GET("/api/admin/settings", init),
  );
  return result !== null && "data" in result
    ? result.data.agentCanPublish
    : false;
}
