import type { Block, BlockType } from "./types";

/** Types de bloc, dans l'ordre de la liste « Type de bloc ». */
export const BLOCK_TYPES: readonly BlockType[] = [
  "hero",
  "rich_text",
  "steps",
  "case_study_highlight",
  "checklist",
  "references",
  "reviews",
  "faq",
  "cta",
  "key_figures",
];

export const BLOCK_TYPE_LABELS: Record<BlockType, string> = {
  hero: "Accroche",
  rich_text: "Texte libre",
  steps: "Étapes",
  case_study_highlight: "Étude de cas mise en avant",
  checklist: "Liste de points",
  references: "Références",
  reviews: "Avis",
  faq: "Questions fréquentes",
  cta: "Appel à l'action",
  key_figures: "Chiffres clés",
};

export function isBlockType(value: unknown): value is BlockType {
  return (BLOCK_TYPES as readonly unknown[]).includes(value);
}

/** Libelles du referencement de la page (memes que ceux des articles). */
export const SEO_LABELS = {
  seoTitle: "Titre de référencement (optionnel)",
  description: "Description",
} as const;

const LINK = { label: "Libellé du bouton", href: "Lien du bouton" };
const SECONDARY = {
  label: "Libellé du second bouton (optionnel)",
  href: "Lien du second bouton (optionnel)",
};

/**
 * Libelle de chaque champ, par type de bloc : un libelle stable par champ,
 * le meme dans le formulaire et dans la comparaison des revisions. Les champs
 * d'un element de liste s'ecrivent `items.*.champ` ; un element texte seul,
 * `items.*`.
 */
export const FIELD_LABELS: Record<BlockType, Record<string, string>> = {
  hero: {
    eyebrow: "Sur-titre (optionnel)",
    title: "Titre",
    lead: "Texte d'introduction",
    "primaryCta.label": LINK.label,
    "primaryCta.href": LINK.href,
    "secondaryCta.label": SECONDARY.label,
    "secondaryCta.href": SECONDARY.href,
    "portrait.mediaId": "Portrait (optionnel)",
    "portrait.alt": "Texte alternatif du portrait",
    bio: "Bio (Markdown, optionnelle, affichée avec le portrait)",
  },
  rich_text: {
    title: "Titre (optionnel)",
    body: "Texte (Markdown)",
  },
  steps: {
    title: "Titre",
    numbered: "Étapes numérotées",
    "items.*.label": "Repère (optionnel)",
    "items.*.title": "Titre de l'étape",
    "items.*.text": "Texte",
  },
  case_study_highlight: {
    eyebrow: "Sur-titre (optionnel)",
    caseStudyId: "Étude de cas",
    title: "Titre (optionnel, sinon celui de l'étude)",
    intro: "Introduction (Markdown, optionnelle, sinon le résumé de l'étude)",
    quote: "Citation (optionnelle)",
    "checklist.title": "Titre de la liste (optionnelle)",
    "checklist.items.*": "Point",
    "checklist.footnote": "Note de la liste (optionnelle)",
    "links.*.label": "Libellé du lien",
    "links.*.href": "Lien",
  },
  checklist: {
    title: "Titre",
    "items.*": "Point",
    footnote: "Note (optionnelle)",
  },
  references: {
    title: "Titre",
    "items.*.period": "Période (optionnelle)",
    "items.*.title": "Titre de la mission",
    "items.*.text": "Texte",
    "items.*.caseStudyId": "Étude de cas (optionnelle)",
    footnote: "Note (optionnelle)",
  },
  reviews: {
    title: "Titre",
    max: "Nombre d'avis affichés",
  },
  faq: {
    title: "Titre",
    "items.*.question": "Question",
    "items.*.answer": "Réponse (Markdown)",
  },
  cta: {
    title: "Titre",
    text: "Texte (Markdown, optionnel)",
    "button.label": LINK.label,
    "button.href": LINK.href,
    "secondary.label": SECONDARY.label,
    "secondary.href": SECONDARY.href,
    showAvailability: "Afficher la disponibilité",
  },
  key_figures: {
    eyebrow: "Sur-titre (optionnel)",
    title: "Titre (optionnel)",
    "items.*.value": "Valeur",
    "items.*.unit": "Unité (optionnelle)",
    "items.*.label": "Libellé",
    "items.*.approximate": "Valeur approchée",
    footnote: "Note (optionnelle)",
  },
};

/** Champs Markdown (saisis dans une zone de texte, compares ligne par ligne). */
export const MARKDOWN_FIELDS: Record<BlockType, readonly string[]> = {
  hero: ["bio"],
  rich_text: ["body"],
  steps: [],
  case_study_highlight: ["intro"],
  checklist: [],
  references: [],
  reviews: [],
  faq: ["items.*.answer"],
  cta: ["text"],
  key_figures: [],
};

/** Nom d'un element de liste (legende « Étape 2 ») et de l'element vide a ajouter. */
export const ITEM_LABELS: Record<string, { item: string; add: string }> = {
  "steps.items": { item: "Étape", add: "Nouvelle étape" },
  "case_study_highlight.checklist.items": {
    item: "Point",
    add: "Nouveau point",
  },
  "case_study_highlight.links": { item: "Lien", add: "Nouveau lien" },
  "checklist.items": { item: "Point", add: "Nouveau point" },
  "references.items": { item: "Référence", add: "Nouvelle référence" },
  "faq.items": { item: "Question", add: "Nouvelle question" },
  "key_figures.items": { item: "Chiffre", add: "Nouveau chiffre" },
};

/** Chemin de champ generique : les index deviennent `*` (`items.2.title` → `items.*.title`). */
export function genericPath(path: string): string {
  return path.replace(/(^|\.)\d+(?=\.|$)/g, "$1*");
}

/** Libelle du champ `path` d'un bloc (`items.2.title` → « Titre de l'étape »). */
export function fieldLabel(type: BlockType, path: string): string {
  return FIELD_LABELS[type][genericPath(path)] ?? path;
}

export function isMarkdownField(type: BlockType, path: string): boolean {
  return MARKDOWN_FIELDS[type].includes(genericPath(path));
}

export const UNTITLED = "Sans titre";

/**
 * Titre d'un bloc pour son resume : son titre, sinon (etude mise en avant)
 * celui de l'etude de cas, sinon « Sans titre ».
 */
export function blockTitle(
  block: Block,
  caseStudyTitle: (id: string) => string | undefined = () => undefined,
): string {
  const title = "title" in block ? (block.title ?? "").trim() : "";
  if (title !== "") {
    return title;
  }
  if (block.type === "case_study_highlight" && block.caseStudyId !== "") {
    return caseStudyTitle(block.caseStudyId) ?? UNTITLED;
  }
  return UNTITLED;
}

/** Resume d'un bloc : « 2. Étapes — Comment je travaille ». */
export function blockSummary(
  index: number,
  block: Block,
  caseStudyTitle?: (id: string) => string | undefined,
): string {
  return `${index + 1}. ${BLOCK_TYPE_LABELS[block.type]} — ${blockTitle(block, caseStudyTitle)}`;
}
