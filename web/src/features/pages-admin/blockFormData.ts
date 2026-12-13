import { parseFigureValue } from "@/features/figures/parseFigureValue";
import { isBlockType } from "./blockLabels";
import type {
  Block,
  BlockLink,
  BlockOf,
  BlockType,
  PageContent,
} from "./types";

/**
 * Formulaire de l'editeur → contenu de page dans la forme que `PUT
 * /api/admin/pages/{key}` accepte telle quelle.
 *
 * Les champs d'un bloc s'appellent `blocks.<i>.<chemin>`, ou le chemin est
 * celui des violations de l'API, index en notation pointee
 * (`blocks.1.items.0.title` pour `blocks[1].items[0].title`). L'index fixe
 * l'ordre, pas l'ordre des champs dans le formulaire. Un element de liste
 * dont tous les champs sont vides est retire (c'est l'element vide propose
 * pour en ajouter un) ; un champ facultatif vide vaut `null`. L'API verifie
 * le reste (champs obligatoires, longueurs, liens).
 */

type Tree = { [key: string]: Tree | string };

function insert(tree: Tree, path: readonly string[], value: string): void {
  const [head, ...rest] = path;
  if (head === undefined) {
    return;
  }
  if (rest.length === 0) {
    tree[head] = value;
    return;
  }
  const child = tree[head];
  const node: Tree = typeof child === "object" ? child : {};
  tree[head] = node;
  insert(node, rest, value);
}

function node(tree: Tree, key: string): Tree {
  const child = tree[key];
  return typeof child === "object" ? child : {};
}

/** Enfants d'indices numeriques, dans l'ordre des indices. */
function list(tree: Tree, key: string): (Tree | string)[] {
  const child = node(tree, key);
  return Object.keys(child)
    .filter((index) => /^\d+$/.test(index))
    .sort((a, b) => Number(a) - Number(b))
    .map((index) => child[index] as Tree | string);
}

function str(tree: Tree, key: string): string {
  const value = tree[key];
  return typeof value === "string" ? value : "";
}

function blank(value: string | null): boolean {
  return value === null || value.trim() === "";
}

function opt(tree: Tree, key: string): string | null {
  const value = str(tree, key);
  return blank(value) ? null : value;
}

/** Case a cocher : absente du formulaire quand elle est decochee. */
function bool(tree: Tree, key: string): boolean {
  const value = str(tree, key);
  return value === "on" || value === "true";
}

function int(tree: Tree, key: string): number {
  const value = Number.parseInt(str(tree, key), 10);
  return Number.isNaN(value) ? 0 : value;
}

function link(tree: Tree, key: string): BlockLink {
  const value = node(tree, key);
  return { label: str(value, "label"), href: str(value, "href") };
}

function optLink(tree: Tree, key: string): BlockLink | null {
  const value = link(tree, key);
  return blank(value.label) && blank(value.href) ? null : value;
}

/** Elements objets d'une liste, sans ceux dont tous les champs sont vides. */
function items<T extends object>(
  tree: Tree,
  key: string,
  read: (item: Tree) => T,
): T[] {
  return list(tree, key)
    .map((item) => read(typeof item === "object" ? item : {}))
    .filter((item) =>
      Object.values(item).some((value: unknown) => {
        if (typeof value === "string") {
          return !blank(value);
        }
        // Une case decochee est vide, une case cochee ne l'est pas.
        return typeof value === "boolean" ? value : value !== null;
      }),
    );
}

/** Elements texte d'une liste, sans les vides. */
function texts(tree: Tree, key: string): string[] {
  return list(tree, key).filter(
    (item): item is string => typeof item === "string" && !blank(item),
  );
}

type Reader<T extends BlockType> = (
  tree: Tree,
) => Omit<BlockOf<T>, "id" | "type">;

const READERS: { [T in BlockType]: Reader<T> } = {
  hero: (tree) => {
    const portrait = node(tree, "portrait");
    const mediaId = str(portrait, "mediaId");
    const alt = str(portrait, "alt");
    return {
      eyebrow: opt(tree, "eyebrow"),
      title: str(tree, "title"),
      lead: str(tree, "lead"),
      primaryCta: link(tree, "primaryCta"),
      secondaryCta: optLink(tree, "secondaryCta"),
      portrait: blank(mediaId) && blank(alt) ? null : { mediaId, alt },
      bio: opt(tree, "bio"),
    };
  },
  rich_text: (tree) => ({ title: opt(tree, "title"), body: str(tree, "body") }),
  steps: (tree) => ({
    title: str(tree, "title"),
    numbered: bool(tree, "numbered"),
    items: items(tree, "items", (item) => ({
      label: opt(item, "label"),
      title: str(item, "title"),
      text: str(item, "text"),
    })),
  }),
  case_study_highlight: (tree) => {
    const parts = node(tree, "checklist");
    const checklist = {
      title: str(parts, "title"),
      items: texts(parts, "items"),
      footnote: opt(parts, "footnote"),
    };
    const emptyChecklist =
      blank(checklist.title) &&
      checklist.items.length === 0 &&
      checklist.footnote === null;
    return {
      eyebrow: opt(tree, "eyebrow"),
      caseStudyId: str(tree, "caseStudyId"),
      title: opt(tree, "title"),
      intro: opt(tree, "intro"),
      quote: opt(tree, "quote"),
      checklist: emptyChecklist ? null : checklist,
      links: items(tree, "links", (item) => ({
        label: str(item, "label"),
        href: str(item, "href"),
      })),
    };
  },
  checklist: (tree) => ({
    title: str(tree, "title"),
    items: texts(tree, "items"),
    footnote: opt(tree, "footnote"),
  }),
  references: (tree) => ({
    title: str(tree, "title"),
    items: items(tree, "items", (item) => ({
      period: opt(item, "period"),
      title: str(item, "title"),
      text: str(item, "text"),
      caseStudyId: opt(item, "caseStudyId"),
    })),
    footnote: opt(tree, "footnote"),
  }),
  reviews: (tree) => ({ title: str(tree, "title"), max: int(tree, "max") }),
  faq: (tree) => ({
    title: str(tree, "title"),
    items: items(tree, "items", (item) => ({
      question: str(item, "question"),
      answer: str(item, "answer"),
    })),
  }),
  cta: (tree) => ({
    title: str(tree, "title"),
    text: opt(tree, "text"),
    button: link(tree, "button"),
    secondary: optLink(tree, "secondary"),
    showAvailability: bool(tree, "showAvailability"),
  }),
  key_figures: (tree) => ({
    eyebrow: opt(tree, "eyebrow"),
    title: opt(tree, "title"),
    items: items(tree, "items", (item) => ({
      // Un texte non numerique part tel quel : l'API repond 422 sur ce champ.
      value: parseFigureValue(str(item, "value")) as number,
      unit: opt(item, "unit"),
      label: str(item, "label"),
      approximate: bool(item, "approximate"),
    })),
    footnote: opt(tree, "footnote"),
  }),
};

function readBlock(tree: Tree): Block | null {
  const type = str(tree, "type");
  if (!isBlockType(type)) {
    return null;
  }
  const read = READERS[type] as Reader<BlockType>;
  return { id: str(tree, "id"), type, ...read(tree) } as Block;
}

/**
 * Fins de ligne en `\n` : le navigateur envoie celles d'une zone de texte en
 * CRLF ; sans cela, un Markdown intact paraitrait modifie (revision, diff).
 */
function lf(value: string): string {
  return value.replace(/\r\n?/g, "\n");
}

export function blockFormData(data: FormData): PageContent {
  const tree: Tree = {};
  for (const [key, value] of data.entries()) {
    if (key.startsWith("blocks.") && typeof value === "string") {
      insert(tree, key.split("."), lf(value));
    }
  }
  const seoTitle = data.get("seoTitle");
  const description = data.get("description");
  return {
    seoTitle:
      typeof seoTitle === "string" && !blank(seoTitle) ? lf(seoTitle) : null,
    description: typeof description === "string" ? lf(description) : "",
    blocks: list(tree, "blocks").flatMap((block) => {
      const read = typeof block === "object" ? readBlock(block) : null;
      return read === null ? [] : [read];
    }),
  };
}

const EMPTY_LINK: BlockLink = { label: "", href: "" };

const EMPTY: { [T in BlockType]: Omit<BlockOf<T>, "id" | "type"> } = {
  hero: {
    eyebrow: null,
    title: "",
    lead: "",
    primaryCta: EMPTY_LINK,
    secondaryCta: null,
    portrait: null,
    bio: null,
  },
  rich_text: { title: null, body: "" },
  steps: { title: "", numbered: true, items: [] },
  case_study_highlight: {
    eyebrow: null,
    caseStudyId: "",
    title: null,
    intro: null,
    quote: null,
    checklist: null,
    links: [],
  },
  checklist: { title: "", items: [], footnote: null },
  references: { title: "", items: [], footnote: null },
  reviews: { title: "", max: 3 },
  faq: { title: "", items: [] },
  cta: {
    title: "",
    text: null,
    button: EMPTY_LINK,
    secondary: null,
    showAvailability: false,
  },
  key_figures: { eyebrow: null, title: null, items: [], footnote: null },
};

/** Bloc vide d'un type, a remplir dans l'editeur. */
export function newBlock(type: BlockType, id: string): Block {
  return { id, type, ...structuredClone(EMPTY[type]) } as Block;
}

/** Echange le bloc `index` avec son voisin (`delta` : -1 monte, +1 descend). */
export function moveBlock(
  blocks: readonly Block[],
  index: number,
  delta: -1 | 1,
): Block[] {
  const target = index + delta;
  const moved = [...blocks];
  const [from, to] = [moved[index], moved[target]];
  if (from === undefined || to === undefined) {
    return moved;
  }
  moved[index] = to;
  moved[target] = from;
  return moved;
}

export function removeBlock(blocks: readonly Block[], index: number): Block[] {
  return blocks.filter((_, at) => at !== index);
}

/** Ajoute un bloc vide en fin de page ; l'accroche, toujours en tete. */
export function addBlock(
  blocks: readonly Block[],
  type: BlockType,
  id: string,
): Block[] {
  const block = newBlock(type, id);
  return type === "hero" ? [block, ...blocks] : [...blocks, block];
}

/**
 * Applique le bouton qui a envoye le formulaire : `save`, `add` (type choisi,
 * nouvel id), `up:<i>`, `down:<i>`, `delete:<i>`. Toute autre valeur, ou un
 * index hors liste, laisse la liste telle quelle.
 */
export function applyIntent(
  blocks: readonly Block[],
  intent: string,
  newType: string,
  newId: string,
): Block[] {
  if (intent === "add") {
    return isBlockType(newType)
      ? addBlock(blocks, newType, newId)
      : [...blocks];
  }
  const match = /^(up|down|delete):(\d+)$/.exec(intent);
  const index = Number(match?.[2]);
  if (match === null || index >= blocks.length) {
    return [...blocks];
  }
  if (match[1] === "delete") {
    return removeBlock(blocks, index);
  }
  return moveBlock(blocks, index, match[1] === "up" ? -1 : 1);
}
