import "server-only";
import { read } from "@/features/articles/adminReads";
import { statusLabel } from "@/features/articles/statusLabel";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import type { CaseStudyOption, PageAdminView, PageKey } from "./types";

type Schemas = components["schemas"];

/** Les pages fixes, dans l'ordre de la navigation ; `null` si la lecture echoue. */
export async function listAdminPages(
  token: string,
): Promise<Schemas["PageAdminSummary"][] | null> {
  const result = await read("listAdminPages", (init) =>
    adminApi(token).GET("/api/admin/pages", init),
  );
  return result !== null && "data" in result ? result.data : null;
}

export async function getAdminPage(
  token: string,
  key: PageKey,
): Promise<PageAdminView | "not_found" | null> {
  const result = await read("getAdminPage", (init) =>
    adminApi(token).GET("/api/admin/pages/{key}", {
      ...init,
      params: { path: { key } },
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

/**
 * Toutes les etudes de cas, quel que soit leur statut (un bloc peut viser un
 * brouillon), statut dans le libelle : « ArchiLAN (Brouillon) ».
 */
export async function listCaseStudyOptions(
  token: string,
): Promise<CaseStudyOption[] | null> {
  const result = await read("listCaseStudyOptions", (init) =>
    adminApi(token).GET("/api/admin/case-studies", init),
  );
  if (result === null || !("data" in result)) {
    return null;
  }
  return result.data.map((study) => ({
    id: study.id,
    label: `${study.title} (${statusLabel(study.status, study.scheduled)})`,
  }));
}
