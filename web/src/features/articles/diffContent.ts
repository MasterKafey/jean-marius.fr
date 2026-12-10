import { diffLines, diffWords } from "diff";
import type { components } from "@/lib/api/schema";
import { ARTICLE_FIELDS, type ArticleField } from "./messages";

export type ContentView = components["schemas"]["ArticleContentView"];

/** Morceau d'un champ compare : ajoute, retire, ou commun aux deux versions. */
export type DiffPart = { value: string; added?: boolean; removed?: boolean };

export type CoverSide = { url: string; alt: string } | null;

export type FieldDiff = {
  field: ArticleField;
  /** Libelle identique a celui du formulaire d'edition. */
  label: string;
  kind: "unchanged" | "changed";
  /** Champs texte et categorie (par son nom). Absent pour la couverture. */
  parts?: DiffPart[];
  /** Couverture : miniatures en ligne et proposee (`null` : aucune image). */
  cover?: { before: CoverSide; after: CoverSide };
};

/** Libelles du formulaire (`ArticleForm`, `CoverField`, `MarkdownField`). */
export const FIELD_LABELS: Record<ArticleField, string> = {
  title: "Titre",
  seoTitle: "Titre de référencement (optionnel)",
  slug: "Slug",
  description: "Description",
  categoryId: "Catégorie",
  coverMediaId: "Image de couverture",
  coverAlt: "Texte alternatif",
  body: "Contenu (Markdown)",
};

export const NO_CATEGORY = "Aucune catégorie";

type TextField = Exclude<ArticleField, "categoryId" | "coverMediaId">;

function clean(parts: readonly DiffPart[]): DiffPart[] {
  return parts
    .filter((part) => part.value !== "")
    .map((part) => ({
      value: part.value,
      ...(part.added ? { added: true } : {}),
      ...(part.removed ? { removed: true } : {}),
    }));
}

function textOf(content: ContentView, field: TextField): string {
  return content[field] ?? "";
}

function coverOf(content: ContentView): CoverSide {
  return content.coverMediaId === null || content.coverUrl === null
    ? null
    : { url: content.coverUrl, alt: content.coverAlt ?? "" };
}

/**
 * Compare le contenu en ligne et la revision, champ par champ : le corps
 * ligne par ligne (`diffLines`), les autres textes mot par mot (`diffWords`),
 * la categorie par son nom, la couverture par ses deux miniatures.
 *
 * Un champ est « changed » quand sa valeur differe (texte absent = vide ;
 * categorie et couverture par identifiant) : c'est la comparaison qui fait
 * foi, meme si `changedFields` de l'API disait autre chose.
 *
 * Ordre fixe : champs modifies dans l'ordre du formulaire, puis inchanges.
 */
export function diffContent(
  live: ContentView,
  revision: ContentView,
  categories: readonly { id: string; name: string }[] = [],
): FieldDiff[] {
  const categoryName = (id: string | null): string =>
    id === null
      ? NO_CATEGORY
      : (categories.find((category) => category.id === id)?.name ?? id);

  const fields = ARTICLE_FIELDS.map((field): FieldDiff => {
    const label = FIELD_LABELS[field];

    if (field === "categoryId") {
      const before = categoryName(live.categoryId);
      const after = categoryName(revision.categoryId);
      return live.categoryId === revision.categoryId
        ? { field, label, kind: "unchanged", parts: [{ value: after }] }
        : {
            field,
            label,
            kind: "changed",
            parts: [
              { value: before, removed: true },
              { value: " → " },
              { value: after, added: true },
            ],
          };
    }

    if (field === "coverMediaId") {
      return {
        field,
        label,
        kind:
          live.coverMediaId === revision.coverMediaId ? "unchanged" : "changed",
        cover: { before: coverOf(live), after: coverOf(revision) },
      };
    }

    const before = textOf(live, field);
    const after = textOf(revision, field);
    if (before === after) {
      return {
        field,
        label,
        kind: "unchanged",
        parts: clean([{ value: after }]),
      };
    }
    return {
      field,
      label,
      kind: "changed",
      parts: clean(
        field === "body" ? diffLines(before, after) : diffWords(before, after),
      ),
    };
  });

  return [
    ...fields.filter((field) => field.kind === "changed"),
    ...fields.filter((field) => field.kind === "unchanged"),
  ];
}

export type BodyLine = {
  kind: "added" | "removed" | "unchanged";
  text: string;
};

/** Lignes du corps a partir des morceaux de `diffLines` (sans ligne fantome finale). */
export function bodyLines(parts: readonly DiffPart[]): BodyLine[] {
  return parts.flatMap((part) => {
    const kind = part.added ? "added" : part.removed ? "removed" : "unchanged";
    const texts = part.value.split("\n");
    if (part.value.endsWith("\n")) {
      texts.pop();
    }
    return texts.map((text) => ({ kind, text }));
  });
}

export type BodySegment = {
  /** `lines` : montre ; `collapsed` : lignes inchangees repliees. */
  kind: "lines" | "collapsed";
  lines: BodyLine[];
};

/**
 * Regroupe les lignes en blocs : chaque changement garde `context` lignes
 * inchangees avant et apres ; les autres suites de lignes inchangees sont
 * repliees.
 */
export function bodySegments(
  lines: readonly BodyLine[],
  context = 3,
): BodySegment[] {
  const changed = lines.flatMap((line, index) =>
    line.kind === "unchanged" ? [] : [index],
  );
  const visible = lines.map((_, index) =>
    changed.some((at) => Math.abs(at - index) <= context),
  );

  const segments: BodySegment[] = [];
  lines.forEach((line, index) => {
    const kind = visible[index] ? "lines" : "collapsed";
    const last = segments.at(-1);
    if (last?.kind === kind) {
      last.lines.push(line);
    } else {
      segments.push({ kind, lines: [line] });
    }
  });
  return segments;
}

/** « 1 ligne inchangée », « 12 lignes inchangées ». */
export function unchangedLinesLabel(count: number): string {
  return count === 1 ? "1 ligne inchangée" : `${count} lignes inchangées`;
}
