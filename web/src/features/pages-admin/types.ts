import type { components } from "@/lib/api/schema";

type Schemas = components["schemas"];

export type PageKey = Schemas["PageKey"];
export type PageContent = Schemas["PageContentView"];
export type PageAdminView = Schemas["PageAdminView"];
export type Block = PageContent["blocks"][number];
export type BlockType = Block["type"];
export type BlockOf<T extends BlockType> = Extract<Block, { type: T }>;
export type BlockLink = Schemas["Link"];

/** Etude de cas proposee dans les listes « Étude de cas » (tous statuts). */
export type CaseStudyOption = { id: string; label: string };

export const PAGE_KEYS: readonly PageKey[] = [
  "accueil",
  "offre",
  "a-propos",
  "realisations",
  "contact",
  "mentions-legales",
];

export function isPageKey(value: unknown): value is PageKey {
  return (PAGE_KEYS as readonly unknown[]).includes(value);
}
