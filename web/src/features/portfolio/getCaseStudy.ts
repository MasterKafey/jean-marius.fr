import "server-only";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import { readPublic, type NotFound } from "@/features/blog/readPublic";
import { isSummary } from "./getCaseStudies";

export type CaseStudyView = components["schemas"]["PublicCaseStudyView"];

function isCaseStudy(data: CaseStudyView): boolean {
  return (
    isSummary(data) &&
    typeof data.description === "string" &&
    typeof data.body === "string" &&
    Array.isArray(data.figures) &&
    Array.isArray(data.links)
  );
}

/**
 * Une etude de cas publique par slug (courant ou ancien). `'not_found'` sur un
 * 404 ; `null` si l'API est en panne : la page distingue les deux.
 */
export function getCaseStudy(
  slug: string,
): Promise<CaseStudyView | NotFound | null> {
  return readPublic(
    "getCaseStudy",
    () =>
      publicApi.GET("/api/case-studies/{slug}", {
        params: { path: { slug } },
        cache: "no-store",
        signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
      }),
    isCaseStudy,
  );
}
