import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import { readPublic, type NotFound } from "./readPublic";

export type ArticlePage = components["schemas"]["PublicArticlePage"];
export type ArticleSummary = components["schemas"]["PublicArticleSummary"];

function isArticlePage(data: ArticlePage): boolean {
  return (
    Array.isArray(data.items) &&
    Number.isInteger(data.page) &&
    Number.isInteger(data.pageSize) &&
    data.pageSize > 0 &&
    Number.isInteger(data.total) &&
    data.items.every(
      (item) =>
        typeof item?.slug === "string" &&
        typeof item.title === "string" &&
        typeof item.publishedAt === "string" &&
        typeof item.category?.slug === "string",
    )
  );
}

/**
 * Une page d'articles publies, lue a chaque rendu (planification en direct).
 * `'not_found'` : categorie inconnue. `null` : API en panne.
 */
export function getArticles({
  page = 1,
  category,
}: {
  page?: number;
  category?: string;
} = {}): Promise<ArticlePage | NotFound | null> {
  return readPublic(
    "getArticles",
    () =>
      publicApi.GET("/api/articles", {
        params: { query: { page, category } },
        cache: "no-store",
        signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
      }),
    isArticlePage,
  );
}
