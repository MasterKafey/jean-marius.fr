import type { components } from "@/lib/api/schema";

export const REVIEW_ID = "0b8f6a3e-5c1d-4e2a-9f47-1a2b3c4d5e6f";

export const REVIEW_CONTENT: components["schemas"]["ReviewContentViewSchema"] =
  {
    text: "Une plateforme livrée dans les délais, avec une vraie rigueur.",
    author: "Claire Martin",
    authorRole: "CTO",
    source: "malt",
    sourceUrl: "https://www.malt.fr/profile/claire",
    rating: 5,
    receivedOn: "2026-11-02",
  };

export function reviewView(
  overrides: Partial<components["schemas"]["ReviewView"]> = {},
): components["schemas"]["ReviewView"] {
  return {
    id: REVIEW_ID,
    version: 3,
    selected: false,
    content: REVIEW_CONTENT,
    createdAt: "2026-12-10T09:00:00+01:00",
    updatedAt: "2026-12-10T09:00:00+01:00",
    ...overrides,
  };
}
