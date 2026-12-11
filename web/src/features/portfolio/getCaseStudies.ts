import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import {
  isCover,
  isParsableDate,
  isSlug,
  NOT_FOUND,
  readPublic,
} from "@/features/blog/readPublic";

export type CaseStudySummary =
  components["schemas"]["PublicCaseStudySummaryView"];

export function isSummary(item: CaseStudySummary): boolean {
  return (
    isSlug(item?.slug) &&
    typeof item.title === "string" &&
    typeof item.summary === "string" &&
    Array.isArray(item.stack) &&
    isParsableDate(item.publishedAt) &&
    isCover(item.cover)
  );
}

/**
 * Etudes de cas visibles, lues a chaque rendu (publication programmee).
 * `null` (apres un `console.error`) pour tout echec, 404 compris : la liste
 * n'a pas de 404 legitime.
 */
export async function getCaseStudies(): Promise<CaseStudySummary[] | null> {
  const result = await readPublic(
    "getCaseStudies",
    () =>
      publicApi.GET("/api/case-studies", {
        cache: "no-store",
        signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
      }),
    (data) => Array.isArray(data) && data.every(isSummary),
  );
  return result === NOT_FOUND ? null : result;
}
