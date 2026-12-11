import type { components } from "@/lib/api/schema";

export type ArticleStatus = components["schemas"]["PublicationStatus"];

export const ARTICLE_STATUSES: readonly ArticleStatus[] = [
  "draft",
  "in_review",
  "published",
  "unpublished",
];

const LABELS: Record<ArticleStatus, string> = {
  draft: "Brouillon",
  in_review: "En relecture",
  published: "Publié",
  unpublished: "Dépublié",
};

/** Libelle exact d'un statut ; un article publie a date future est « Programmé ». */
export function statusLabel(status: ArticleStatus, scheduled: boolean): string {
  return status === "published" && scheduled ? "Programmé" : LABELS[status];
}

export function isArticleStatus(value: unknown): value is ArticleStatus {
  return (ARTICLE_STATUSES as readonly unknown[]).includes(value);
}

/** Filtres de la liste, dans l'ordre d'affichage (`null` : tous les statuts). */
export const STATUS_FILTERS: readonly {
  value: ArticleStatus | null;
  label: string;
}[] = [
  { value: null, label: "Tous" },
  ...ARTICLE_STATUSES.map((value) => ({ value, label: LABELS[value] })),
];
