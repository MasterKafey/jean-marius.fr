import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import {
  isCover,
  isParsableDate,
  isSlug,
  readPublic,
  type NotFound,
} from "./readPublic";

export type ArticleView = components["schemas"]["PublicArticleView"];

function isArticle(data: ArticleView): boolean {
  return (
    isSlug(data.slug) &&
    typeof data.title === "string" &&
    typeof data.body === "string" &&
    typeof data.description === "string" &&
    isParsableDate(data.publishedAt) &&
    isCover(data.cover) &&
    isSlug(data.category?.slug) &&
    typeof data.category.name === "string"
  );
}

/**
 * Un article public par slug (courant ou ancien). `'not_found'` sur un 404 ;
 * `null` si l'API est en panne : la page distingue les deux.
 */
export function getArticle(
  slug: string,
): Promise<ArticleView | NotFound | null> {
  return readPublic(
    "getArticle",
    () =>
      publicApi.GET("/api/articles/{slug}", {
        params: { path: { slug } },
        cache: "no-store",
        signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
      }),
    isArticle,
  );
}
