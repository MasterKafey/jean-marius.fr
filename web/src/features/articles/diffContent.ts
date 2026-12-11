import { diffLines, diffWordsWithSpace } from "diff";
import type { components } from "@/lib/api/schema";
import { ARTICLE_FIELDS, type ArticleField } from "./messages";

export type ContentView = components["schemas"]["ArticleContentView"];

/** Morceau d'un champ compare : ajoute, retire, ou commun aux deux versions. */
export type DiffPart = { value: string; added?: boolean; removed?: boolean };

/**
 * Une miniature : `null` sans image ; `url: null` quand une image est choisie
 * mais introuvable (pas d'URL, ou une URL qui n'est pas un fichier `/media`).
 */
export type CoverSide = { url: string | null; alt: string } | null;

/**
 * Champ texte a comparer : sa cle, son libelle (celui du formulaire
 * d'edition) et sa forme, qui choisit le diff (`markdown` : ligne par ligne ;
 * `text` : mot par mot).
 */
export type FieldDescriptor<Key extends string = string> = {
  key: Key;
  label: string;
  kind: "text" | "markdown";
};

export type FieldDiff<Key extends string = ArticleField> = {
  field: Key;
  /** Libelle identique a celui du formulaire d'edition. */
  label: string;
  kind: "unchanged" | "changed";
  /** Forme d'un champ texte : `markdown` s'affiche ligne par ligne. */
  format?: FieldDescriptor["kind"];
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

/** Champs texte d'un article, compares par `diffFields`. */
const ARTICLE_TEXT_FIELDS: Record<TextField, FieldDescriptor<TextField>> = {
  title: { key: "title", label: FIELD_LABELS.title, kind: "text" },
  seoTitle: { key: "seoTitle", label: FIELD_LABELS.seoTitle, kind: "text" },
  slug: { key: "slug", label: FIELD_LABELS.slug, kind: "text" },
  description: {
    key: "description",
    label: FIELD_LABELS.description,
    kind: "text",
  },
  coverAlt: { key: "coverAlt", label: FIELD_LABELS.coverAlt, kind: "text" },
  body: { key: "body", label: FIELD_LABELS.body, kind: "markdown" },
};

function clean(parts: readonly DiffPart[]): DiffPart[] {
  return parts
    .filter((part) => part.value !== "")
    .map((part) => ({
      value: part.value,
      ...(part.added ? { added: true } : {}),
      ...(part.removed ? { removed: true } : {}),
    }));
}

/** Seuls les fichiers servis par `/media` (nom = empreinte) deviennent un `src`. */
const MEDIA_URL = /^\/media\/[a-f0-9]{32}\.(?:jpg|png|webp)$/;

export function safeMediaUrl(url: string | null): string | null {
  return url !== null && MEDIA_URL.test(url) ? url : null;
}

function coverOf(content: ContentView): CoverSide {
  return content.coverMediaId === null
    ? null
    : { url: safeMediaUrl(content.coverUrl), alt: content.coverAlt ?? "" };
}

const isMarked = (part: DiffPart) =>
  part.added === true || part.removed === true;

/**
 * Filet de securite : un champ different dont le diff ne marque rien (ex. un
 * changement que l'algorithme jugerait neutre) est montre en entier, ancienne
 * valeur retiree puis nouvelle ajoutee. Jean ne valide jamais un changement
 * invisible.
 */
export function ensureMarked(
  parts: DiffPart[],
  before: string,
  after: string,
): DiffPart[] {
  if (parts.some(isMarked)) {
    return parts;
  }
  return clean([
    { value: before, removed: true },
    { value: after, added: true },
  ]);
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

    return diffField(ARTICLE_TEXT_FIELDS[field], live, revision);
  });

  return changedFirst(fields);
}

/** Valeurs texte comparees : une valeur absente ou `null` vaut le texte vide. */
export type TextValues = Readonly<Record<string, string | null | undefined>>;

function changedFirst<Key extends string>(
  fields: readonly FieldDiff<Key>[],
): FieldDiff<Key>[] {
  return [
    ...fields.filter((field) => field.kind === "changed"),
    ...fields.filter((field) => field.kind === "unchanged"),
  ];
}

function diffField<Key extends string>(
  descriptor: FieldDescriptor<Key>,
  live: TextValues,
  revision: TextValues,
): FieldDiff<Key> {
  const { key: field, label, kind: format } = descriptor;
  const before = live[field] ?? "";
  const after = revision[field] ?? "";
  if (before === after) {
    return {
      field,
      label,
      kind: "unchanged",
      format,
      parts: clean([{ value: after }]),
    };
  }
  return {
    field,
    label,
    kind: "changed",
    format,
    parts: ensureMarked(
      clean(
        format === "markdown"
          ? diffLines(before, after)
          : diffWordsWithSpace(before, after),
      ),
      before,
      after,
    ),
  };
}

/**
 * Compare des champs texte decrits par `descriptors` (libelle et forme) :
 * Markdown ligne par ligne, texte mot par mot. Champs modifies d'abord, dans
 * l'ordre des descripteurs, puis inchanges. Sert aux articles (champs texte)
 * comme aux pages (referencement, champs des blocs).
 */
export function diffFields<Key extends string>(
  live: TextValues,
  revision: TextValues,
  descriptors: readonly FieldDescriptor<Key>[],
): FieldDiff<Key>[] {
  return changedFirst(
    descriptors.map((descriptor) => diffField(descriptor, live, revision)),
  );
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
 * repliees, sauf une suite d'une seule ligne, montree telle quelle (replier
 * une ligne cache autant qu'il montre).
 */
export function bodySegments(
  lines: readonly BodyLine[],
  context = 3,
): BodySegment[] {
  const changed = lines.flatMap((line, index) =>
    line.kind === "unchanged" ? [] : [index],
  );
  const near = lines.map((_, index) =>
    changed.some((at) => Math.abs(at - index) <= context),
  );
  const visible = near.map(
    (shown, index) =>
      shown ||
      (changed.length > 0 &&
        near[index - 1] !== false &&
        near[index + 1] !== false),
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

/** Morceau de texte a afficher : texte brut, ou repere visible d'un blanc invisible. */
export type Token = { text: string } | { marker: string; spoken: string };

const SPECIAL: Record<string, { marker: string; spoken: string }> = {
  " ": { marker: "⍽", spoken: "espace insécable" },
  " ": { marker: "⍽", spoken: "espace fine insécable" },
  "\t": { marker: "→", spoken: "tabulation" },
};

/**
 * Rend visibles les blancs qu'on ne voit pas dans un ajout ou un retrait :
 * espace insecable (fine ou non) et tabulation toujours ; espaces ordinaires
 * quand ils sont plusieurs a la suite, ou tous si `allSpaces` (morceau fait
 * seulement de blancs, fin de ligne). Chaque repere a son texte lu par les
 * lecteurs d'ecran.
 */
export function revealWhitespace(text: string, allSpaces = false): Token[] {
  const tokens: Token[] = [];
  for (const [chunk] of text.matchAll(/ +|[  \t]|[^   \t]+/g)) {
    const special = SPECIAL[chunk];
    if (special) {
      tokens.push(special);
    } else if (chunk.startsWith(" ") && (allSpaces || chunk.length > 1)) {
      tokens.push({
        marker: "·".repeat(chunk.length),
        spoken: chunk.length === 1 ? "espace" : `${chunk.length} espaces`,
      });
    } else {
      tokens.push({ text: chunk });
    }
  }
  return tokens;
}

const TRAILING_BLANKS = /[   \t]+$/;

/** Coupe une ligne en texte et blancs de fin (a montrer explicitement). */
export function splitTrailingBlanks(line: string): [string, string] {
  const match = TRAILING_BLANKS.exec(line);
  return match === null ? [line, ""] : [line.slice(0, match.index), match[0]];
}

/** Vrai si le texte n'est fait que de blancs (espaces, insecables, tabulations). */
export function onlyBlanks(text: string): boolean {
  return /^[   \t]+$/.test(text);
}

/** « 1 ligne inchangée », « 12 lignes inchangées ». */
export function unchangedLinesLabel(count: number): string {
  return count === 1 ? "1 ligne inchangée" : `${count} lignes inchangées`;
}
