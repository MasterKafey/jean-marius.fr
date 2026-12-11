import "server-only";
import { read } from "@/features/articles/adminReads";
import type { ArticleStatus } from "@/features/articles/statusLabel";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

type Schemas = components["schemas"];

/** Etudes de cas de l'admin, filtrees par statut ; `null` si la lecture echoue. */
export async function listAdminCaseStudies(
  token: string,
  status: ArticleStatus | undefined,
): Promise<Schemas["CaseStudyAdminSummary"][] | null> {
  const result = await read("listAdminCaseStudies", (init) =>
    adminApi(token).GET("/api/admin/case-studies", {
      ...init,
      params: { query: status === undefined ? {} : { status } },
    }),
  );
  return result !== null && "data" in result ? result.data : null;
}

export async function getAdminCaseStudy(
  token: string,
  id: string,
): Promise<Schemas["CaseStudyAdminView"] | "not_found" | null> {
  const result = await read("getAdminCaseStudy", (init) =>
    adminApi(token).GET("/api/admin/case-studies/{id}", {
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
