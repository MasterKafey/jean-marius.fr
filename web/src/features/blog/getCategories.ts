import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import { readPublic, type NotFound } from "./readPublic";

export type CategoryView = components["schemas"]["PublicCategoryView"];

function areCategories(data: CategoryView[]): boolean {
  return (
    Array.isArray(data) &&
    data.every(
      (c) =>
        typeof c?.slug === "string" &&
        typeof c.name === "string" &&
        Number.isInteger(c.articleCount),
    )
  );
}

/** Categories ayant au moins un article visible. `null` si l'API est en panne. */
export async function getCategories(): Promise<CategoryView[] | null> {
  const result: CategoryView[] | NotFound | null = await readPublic(
    "getCategories",
    () =>
      publicApi.GET("/api/categories", {
        cache: "no-store",
        signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
      }),
    areCategories,
  );
  return result === "not_found" ? null : result;
}
