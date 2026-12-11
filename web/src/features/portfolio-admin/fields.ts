import {
  diffFields,
  safeMediaUrl,
  type CoverSide,
  type FieldDescriptor,
  type FieldDiff,
} from "@/features/articles/diffContent";
import type { Role } from "@/features/articles/lifecycle";
import type { ArticleStatus } from "@/features/articles/statusLabel";
import type { components } from "@/lib/api/schema";

type Schemas = components["schemas"];

export type CaseStudyContent = Schemas["CaseStudyContentView"];
export type Figure = Schemas["Figure"];
export type CaseStudyLink = Schemas["Link"];

/**
 * Chiffre tel qu'envoye a l'API : une valeur saisie qui n'est pas un nombre
 * part telle quelle, pour que l'API reponde « Valeur invalide. » sous le champ
 * plutot que de la perdre sans bruit.
 */
export type FigureInput = Omit<Figure, "value"> & { value: number | string };

/** Contenu envoye par `POST` et `PUT /api/admin/case-studies` (complet). */
export type CaseStudyPayload = Omit<
  CaseStudyContent,
  "coverUrl" | "figures"
> & {
  figures: FigureInput[];
};

export const MAX_FIGURES = 8;
export const MAX_LINKS = 5;

/** Libelles exacts du formulaire, repris tels quels par la comparaison des revisions. */
export const CASE_STUDY_LABELS = {
  title: "Titre",
  seoTitle: "Titre de référencement (optionnel)",
  slug: "Slug",
  description: "Description",
  client: "Client",
  period: "Période",
  role: "Rôle",
  summary: "Résumé",
  body: "Contenu (Markdown)",
  stack: "Stack (une technologie par ligne)",
  figures: "Chiffres",
  coverMediaId: "Image de couverture",
  coverAlt: "Texte alternatif",
  links: "Liens",
} as const;

export type CaseStudyFieldKey = keyof typeof CASE_STUDY_LABELS;

export const FIGURE_LABELS = {
  value: "Valeur",
  unit: "Unité",
  approximate: "Valeur approchée",
  label: "Libellé",
  asOf: "Date du chiffre",
  sourceUrl: "Source (https)",
} as const;

export const LINK_LABELS = { label: "Libellé du lien", href: "Lien" } as const;

/** Saisie d'un chiffre : tout en texte, sauf la case « Valeur approchée ». */
export type FigureValues = {
  value: string;
  unit: string;
  approximate: boolean;
  label: string;
  asOf: string;
  sourceUrl: string;
};

export type LinkValues = { label: string; href: string };

export type CaseStudyFormValues = {
  title: string;
  seoTitle: string;
  slug: string;
  description: string;
  client: string;
  period: string;
  role: string;
  summary: string;
  body: string;
  /** Une technologie par ligne. */
  stack: string;
  figures: FigureValues[];
  coverMediaId: string;
  coverUrl: string;
  coverAlt: string;
  links: LinkValues[];
};

export const EMPTY_FIGURE: FigureValues = {
  value: "",
  unit: "",
  approximate: false,
  label: "",
  asOf: "",
  sourceUrl: "",
};

export const EMPTY_LINK: LinkValues = { label: "", href: "" };

export const EMPTY_CASE_STUDY_VALUES: CaseStudyFormValues = {
  title: "",
  seoTitle: "",
  slug: "",
  description: "",
  client: "",
  period: "",
  role: "",
  summary: "",
  body: "",
  stack: "",
  figures: [],
  coverMediaId: "",
  coverUrl: "",
  coverAlt: "",
  links: [],
};

/** Nombre affiche dans « Valeur » : virgule decimale, comme a la saisie. */
export function formatFigureValue(value: number): string {
  return String(value).replace(".", ",");
}

/** Espaces admises entre les chiffres (« 1 000 », espaces fines insecables comprises). */
const SPACES = /[\s  ]/g;
const NUMBER = /^-?\d+(?:\.\d+)?$/;

/**
 * « Valeur » saisie → nombre. La virgule decimale est acceptee (« 86,84 » →
 * 86.84). Ce qui n'est pas un nombre est renvoye tel quel : l'API repond
 * « Valeur invalide. » et la saisie reste visible.
 */
export function parseFigureValue(raw: string): number | string {
  const normalised = raw.replace(SPACES, "").replace(",", ".");
  return NUMBER.test(normalised) ? Number(normalised) : raw;
}

/** « Stack » : une technologie par ligne, lignes vides ignorees, CRLF compris. */
export function stackList(text: string): string[] {
  return text
    .split(/\r?\n|\r/)
    .map((line) => line.trim())
    .filter((line) => line !== "");
}

function toFigureValues(figure: Figure): FigureValues {
  return {
    value: formatFigureValue(figure.value),
    unit: figure.unit ?? "",
    approximate: figure.approximate,
    label: figure.label,
    asOf: figure.asOf,
    sourceUrl: figure.sourceUrl ?? "",
  };
}

export function toFormValues(content: CaseStudyContent): CaseStudyFormValues {
  return {
    title: content.title,
    seoTitle: content.seoTitle ?? "",
    slug: content.slug,
    description: content.description,
    client: content.client ?? "",
    period: content.period ?? "",
    role: content.role ?? "",
    summary: content.summary,
    body: content.body,
    stack: content.stack.join("\n"),
    figures: content.figures.map(toFigureValues),
    coverMediaId: content.coverMediaId ?? "",
    coverUrl: content.coverUrl ?? "",
    coverAlt: content.coverAlt ?? "",
    links: content.links.map((link) => ({ ...link })),
  };
}

/**
 * Contenu a pre-remplir, comme pour les articles : sur une etude publiee,
 * l'agent edite la revision en attente (l'API part d'elle) ; Jean edite le
 * contenu en ligne.
 */
export function caseStudyValues(
  study: Readonly<{
    content: CaseStudyContent;
    status: ArticleStatus;
    pendingRevision: { content: CaseStudyContent } | null;
  }>,
  role: Role,
): CaseStudyFormValues {
  const editsRevision =
    role === "agent" &&
    study.status === "published" &&
    study.pendingRevision !== null;
  return toFormValues(
    editsRevision && study.pendingRevision
      ? study.pendingRevision.content
      : study.content,
  );
}

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

function orNull(value: string): string | null {
  return value.trim() === "" ? null : value;
}

/**
 * Elements d'une liste saisie (`<liste>.<i>.<champ>`), dans l'ordre des
 * indices : un objet de chaines par element.
 */
function rows(data: FormData, list: string): Record<string, string>[] {
  const pattern = new RegExp(`^${list}\\.(\\d+)\\.(\\w+)$`);
  const byIndex = new Map<number, Record<string, string>>();
  for (const [key, value] of data.entries()) {
    const match = pattern.exec(key);
    if (match && typeof value === "string") {
      const index = Number(match[1]);
      const row = byIndex.get(index) ?? {};
      row[match[2]!] = value;
      byIndex.set(index, row);
    }
  }
  return [...byIndex.entries()].sort(([a], [b]) => a - b).map(([, row]) => row);
}

const blankRow = (row: Record<string, string>) =>
  Object.values(row).every((value) => value.trim() === "");

/**
 * Formulaire → contenu complet, dans la forme que l'API accepte. Un chiffre
 * ou un lien dont tous les champs sont vides est retire (c'est le groupe vide
 * propose pour en ajouter un) ; un champ facultatif vide vaut `null`. L'API
 * verifie le reste (obligatoires, longueurs, dates, liens).
 */
export function caseStudyContent(data: FormData): CaseStudyPayload {
  return {
    title: text(data, "title"),
    seoTitle: orNull(text(data, "seoTitle")),
    slug: text(data, "slug"),
    description: text(data, "description"),
    client: orNull(text(data, "client")),
    period: orNull(text(data, "period")),
    role: orNull(text(data, "role")),
    summary: text(data, "summary"),
    body: text(data, "body"),
    stack: stackList(text(data, "stack")),
    figures: rows(data, "figures")
      // Case decochee : absente du formulaire, elle ne rend pas le chiffre « rempli ».
      .filter((row) => !blankRow(row))
      .map((row) => ({
        value: parseFigureValue(row.value ?? ""),
        unit: orNull(row.unit ?? ""),
        approximate: row.approximate === "on",
        label: row.label ?? "",
        asOf: row.asOf ?? "",
        sourceUrl: orNull(row.sourceUrl ?? ""),
      })),
    coverMediaId: orNull(text(data, "coverMediaId")),
    coverAlt: orNull(text(data, "coverAlt")),
    links: rows(data, "links")
      .filter((row) => !blankRow(row))
      .map((row) => ({ label: row.label ?? "", href: row.href ?? "" })),
  };
}

/** « ≈ 86,84 % — Couverture de tests (au 2026-11-30, https://…) » : une ligne par chiffre. */
function figureLine(figure: Figure): string {
  const value = `${figure.approximate ? "≈ " : ""}${formatFigureValue(figure.value)}`;
  const unit = figure.unit ? ` ${figure.unit}` : "";
  const source = figure.sourceUrl ? `, ${figure.sourceUrl}` : "";
  return `${value}${unit} — ${figure.label} (au ${figure.asOf}${source})`;
}

/** Valeurs texte comparees : les listes en une ligne par element. */
function diffValues(content: CaseStudyContent): Record<string, string | null> {
  return {
    title: content.title,
    seoTitle: content.seoTitle,
    slug: content.slug,
    description: content.description,
    client: content.client,
    period: content.period,
    role: content.role,
    summary: content.summary,
    body: content.body,
    stack: content.stack.join("\n"),
    figures: content.figures.map(figureLine).join("\n"),
    coverAlt: content.coverAlt,
    links: content.links
      .map((link) => `${link.label} — ${link.href}`)
      .join("\n"),
  };
}

/** Forme de chaque champ texte : Markdown et listes ligne par ligne, le reste mot par mot. */
const KINDS: Record<
  Exclude<CaseStudyFieldKey, "coverMediaId">,
  FieldDescriptor["kind"]
> = {
  title: "text",
  seoTitle: "text",
  slug: "text",
  description: "text",
  client: "text",
  period: "text",
  role: "text",
  summary: "text",
  body: "markdown",
  stack: "markdown",
  figures: "markdown",
  coverAlt: "text",
  links: "markdown",
};

function coverOf(content: CaseStudyContent): CoverSide {
  return content.coverMediaId === null
    ? null
    : { url: safeMediaUrl(content.coverUrl), alt: content.coverAlt ?? "" };
}

/**
 * Compare le contenu en ligne et la revision d'une etude de cas, avec les
 * descripteurs de ses champs (libelles du formulaire) : memes regles que les
 * articles (champs modifies d'abord, dans l'ordre du formulaire ; la
 * couverture par ses miniatures ; les listes ligne par ligne).
 */
export function diffCaseStudy(
  live: CaseStudyContent,
  revision: CaseStudyContent,
): FieldDiff<string>[] {
  const before = diffValues(live);
  const after = diffValues(revision);
  const fields = (Object.keys(CASE_STUDY_LABELS) as CaseStudyFieldKey[]).map(
    (key): FieldDiff<string> => {
      const label = CASE_STUDY_LABELS[key];
      if (key === "coverMediaId") {
        return {
          field: key,
          label,
          kind:
            live.coverMediaId === revision.coverMediaId
              ? "unchanged"
              : "changed",
          cover: { before: coverOf(live), after: coverOf(revision) },
        };
      }
      const [diff] = diffFields(before, after, [
        { key, label, kind: KINDS[key] },
      ]);
      return diff!;
    },
  );
  return [
    ...fields.filter((field) => field.kind === "changed"),
    ...fields.filter((field) => field.kind === "unchanged"),
  ];
}
