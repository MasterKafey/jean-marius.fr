import type { CaseStudyContent, CaseStudyPayload } from "./fields";

// Etude de cas de test dont tous les champs sont remplis, dans la forme
// renvoyee par GET /api/admin/case-studies/{id}.

export const CASE_STUDY_ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";
export const MEDIA_ID = "0190a0b4-2f1e-7c3a-9b1d-000000000002";

export const FULL_CONTENT: CaseStudyContent = {
  title: "Plateforme ArchiLAN",
  seoTitle: "ArchiLAN, une plateforme associative",
  slug: "plateforme-archilan",
  description: "Une plateforme menée de bout en bout.",
  client: "ArchiLAN",
  period: "2024 – 2026",
  role: "Architecte et seul ingénieur",
  summary: "Un résumé\nsur deux lignes.",
  body: "# Contexte\n\nDu texte.\n",
  stack: ["PHP 8.4", "Next.js", "PostgreSQL"],
  figures: [
    {
      value: 86.84,
      unit: "%",
      approximate: false,
      label: "Couverture de tests",
      asOf: "2026-11-30",
      sourceUrl: "https://archilan.fr/qualite",
    },
    {
      value: -1200,
      unit: null,
      approximate: true,
      label: "Lignes retirées",
      asOf: "2026-10-01",
      sourceUrl: null,
    },
  ],
  coverMediaId: MEDIA_ID,
  coverAlt: "Le tableau de bord",
  coverUrl: "/media/0123456789abcdef0123456789abcdef.png",
  links: [
    { label: "Le site", href: "https://archilan.fr" },
    { label: "L'offre", href: "/offre" },
  ],
};

export function caseStudyView(overrides: Record<string, unknown> = {}) {
  return {
    id: CASE_STUDY_ID,
    status: "draft" as const,
    scheduled: false,
    version: 4,
    content: FULL_CONTENT,
    pendingRevision: null,
    publishedAt: null,
    formerSlugs: [],
    createdAt: "2026-12-10T09:00:00+01:00",
    updatedAt: "2026-12-10T09:00:00+01:00",
    ...overrides,
  };
}

/** Le contenu tel que le formulaire l'envoie : sans `coverUrl`, que l'API calcule. */
export function payloadOf(content: CaseStudyContent): CaseStudyPayload {
  const payload: Partial<CaseStudyContent> = { ...content };
  delete payload.coverUrl;
  return payload as CaseStudyPayload;
}
