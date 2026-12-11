import type { components } from "@/lib/api/schema";

type Schemas = components["schemas"];

export type ReviewSource = Schemas["ReviewContentInput"]["source"];

/** Plateformes admises, dans l'ordre du menu. */
export const REVIEW_SOURCES: readonly { value: ReviewSource; label: string }[] =
  [
    { value: "malt", label: "Malt" },
    { value: "codeur", label: "Codeur" },
    { value: "linkedin", label: "LinkedIn" },
  ];

export const SOURCE_LABELS: Record<ReviewSource, string> = {
  malt: "Malt",
  codeur: "Codeur",
  linkedin: "LinkedIn",
};

export const REVIEW_LABELS = {
  text: "Texte",
  author: "Auteur",
  authorRole: "Rôle de l'auteur",
  source: "Source",
  sourceUrl: "Lien vers l'avis (https)",
  rating: "Note (1 à 5)",
  receivedOn: "Date de réception",
} as const;

/** Valeurs du formulaire : tout en texte, comme les champs. */
export type ReviewFormValues = {
  text: string;
  author: string;
  authorRole: string;
  source: ReviewSource;
  sourceUrl: string;
  rating: string;
  receivedOn: string;
};

export const EMPTY_REVIEW_VALUES: ReviewFormValues = {
  text: "",
  author: "",
  authorRole: "",
  source: "malt",
  sourceUrl: "",
  rating: "",
  receivedOn: "",
};

export function toReviewValues(
  content: Schemas["ReviewContentViewSchema"],
): ReviewFormValues {
  return {
    text: content.text,
    author: content.author,
    authorRole: content.authorRole ?? "",
    source: content.source,
    sourceUrl: content.sourceUrl,
    rating: content.rating === null ? "" : String(content.rating),
    receivedOn: content.receivedOn ?? "",
  };
}

function textOf(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

function nullable(value: string): string | null {
  return value.trim() === "" ? null : value;
}

/**
 * Contenu envoye a l'API, complet (une cle absente garderait l'ancienne
 * valeur) : un champ optionnel vide part en `null`. Une note qui n'est pas un
 * nombre part telle quelle : l'API repond « Valeur invalide. » sous le champ.
 */
export function reviewContent(data: FormData): Schemas["ReviewContentInput"] {
  const rating = textOf(data, "rating").trim();
  const number = Number(rating);
  return {
    text: textOf(data, "text"),
    author: textOf(data, "author"),
    authorRole: nullable(textOf(data, "authorRole")),
    source: textOf(data, "source") as ReviewSource,
    sourceUrl: textOf(data, "sourceUrl").trim(),
    rating: (rating === ""
      ? null
      : Number.isFinite(number)
        ? number
        : rating) as number | null,
    receivedOn: nullable(textOf(data, "receivedOn")),
  };
}

const LIST_TEXT_MAX = 160;

/** Texte de la liste : 160 caracteres au plus, coupe sur un mot si possible, puis « … ». */
export function truncateReviewText(value: string): string {
  if (value.length <= LIST_TEXT_MAX) {
    return value;
  }
  const cut = value.slice(0, LIST_TEXT_MAX);
  const space = cut.lastIndexOf(" ");
  return `${(space > LIST_TEXT_MAX / 2 ? cut.slice(0, space) : cut).trimEnd()}…`;
}
