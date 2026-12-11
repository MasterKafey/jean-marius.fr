import {
  diffFields,
  type FieldDescriptor,
  type FieldDiff,
} from "@/features/articles/diffContent";
import {
  FIELD_LABELS,
  fieldLabel,
  genericPath,
  isMarkdownField,
  ITEM_LABELS,
} from "./blockLabels";
import type { Block, BlockType } from "./types";

export type BlockChangeKind =
  "added" | "removed" | "moved" | "changed" | "unchanged";

export type BlockChange = {
  id: string;
  type: BlockType;
  /** Position dans la revision (dans le contenu en ligne pour un bloc retire). */
  index: number;
  kind: BlockChangeKind;
  /** Bloc deplace (modifie ou non) : position en ligne et position proposee. */
  from?: number;
  to?: number;
  /** Champs compares : bloc modifie, ajoute (tout ajoute) ou retire (tout retire). */
  fields?: FieldDiff<string>[];
  /** Bloc tel qu'il sera (tel qu'il etait, s'il est retire). */
  block: Block;
};

/** Nom d'une etude de cas d'apres son id (`undefined` si inconnue). */
export type CaseStudyTitle = (id: string) => string | undefined;

/** Libelle d'un champ, prefixe par l'element de liste (« Étape 2 : Texte »). */
function flatLabel(type: BlockType, path: string): string {
  const label = fieldLabel(type, path);
  const match = /^(.*?)\.(\d+)(?:\.|$)/.exec(path);
  const list = match ? ITEM_LABELS[`${type}.${match[1]}`] : undefined;
  if (!match || !list) {
    return label;
  }
  const item = `${list.item} ${Number(match[2]) + 1}`;
  return label === list.item ? item : `${item} : ${label}`;
}

/**
 * Un bloc a plat, en champs texte libelles : un chemin par valeur
 * (`items.0.title`), oui/non pour une case, le nom d'une etude de cas
 * plutot que son id. Un objet facultatif absent (second bouton) n'a pas de
 * champ ; un texte facultatif absent vaut le texte vide.
 */
export function blockFields(
  block: Block,
  caseStudyTitle: CaseStudyTitle,
): { descriptors: FieldDescriptor[]; values: Record<string, string> } {
  const { type } = block;
  const labels = FIELD_LABELS[type];
  const descriptors: FieldDescriptor[] = [];
  const values: Record<string, string> = {};

  const add = (path: string, value: string) => {
    descriptors.push({
      key: path,
      label: flatLabel(type, path),
      kind: isMarkdownField(type, path) ? "markdown" : "text",
    });
    values[path] = value;
  };

  const walk = (value: unknown, path: string): void => {
    if (typeof value === "string" || value === null) {
      if (value === null && labels[genericPath(path)] === undefined) {
        return;
      }
      const text = value ?? "";
      add(
        path,
        path.endsWith("caseStudyId") && text !== ""
          ? (caseStudyTitle(text) ?? text)
          : text,
      );
    } else if (typeof value === "boolean") {
      add(path, value ? "Oui" : "Non");
    } else if (typeof value === "number") {
      add(path, String(value));
    } else if (Array.isArray(value)) {
      value.forEach((item, index) => walk(item, `${path}.${index}`));
    } else if (typeof value === "object") {
      for (const [key, child] of Object.entries(value)) {
        walk(child, path === "" ? key : `${path}.${key}`);
      }
    }
  };

  const fields = Object.fromEntries(
    Object.entries(block).filter(([key]) => key !== "id" && key !== "type"),
  );
  walk(fields, "");
  return { descriptors, values };
}

/** JSON aux cles triees : l'ordre des cles ne compte pas. */
function canonical(value: unknown): string {
  return JSON.stringify(value, (_, inner: unknown) =>
    inner !== null && typeof inner === "object" && !Array.isArray(inner)
      ? Object.fromEntries(
          Object.entries(inner).sort(([a], [b]) => (a < b ? -1 : 1)),
        )
      : inner,
  );
}

/** Ids d'une plus longue sous-suite commune : les autres blocs communs ont bouge. */
function longestCommon(
  a: readonly string[],
  b: readonly string[],
): Set<string> {
  const lengths = Array.from({ length: a.length + 1 }, () =>
    new Array<number>(b.length + 1).fill(0),
  );
  for (let i = a.length - 1; i >= 0; i--) {
    for (let j = b.length - 1; j >= 0; j--) {
      lengths[i]![j] =
        a[i] === b[j]
          ? lengths[i + 1]![j + 1]! + 1
          : Math.max(lengths[i + 1]![j]!, lengths[i]![j + 1]!);
    }
  }
  const kept = new Set<string>();
  let [i, j] = [0, 0];
  while (i < a.length && j < b.length) {
    if (a[i] === b[j]) {
      kept.add(a[i]!);
      i++;
      j++;
    } else if (lengths[i + 1]![j]! >= lengths[i]![j + 1]!) {
      i++;
    } else {
      j++;
    }
  }
  return kept;
}

function compare(
  before: Block | null,
  after: Block | null,
  caseStudyTitle: CaseStudyTitle,
): FieldDiff<string>[] {
  const live = before ? blockFields(before, caseStudyTitle) : null;
  const revision = after ? blockFields(after, caseStudyTitle) : null;
  const descriptors = [...(revision?.descriptors ?? [])];
  for (const descriptor of live?.descriptors ?? []) {
    if (!descriptors.some((known) => known.key === descriptor.key)) {
      descriptors.push(descriptor);
    }
  }
  return diffFields(live?.values ?? {}, revision?.values ?? {}, descriptors);
}

/**
 * Compare les blocs en ligne et ceux de la revision, apparies par `id` :
 * ajoutes, retires, deplaces, modifies (un bloc deplace et modifie est
 * « changed » avec `from`/`to`), inchanges. Les deplacements sont les blocs
 * communs hors d'une plus longue sous-suite commune : un echange de deux
 * blocs peut n'en signaler qu'un. Ordre : celui de la revision, puis les
 * blocs retires.
 */
export function diffBlocks(
  live: readonly Block[],
  revision: readonly Block[],
  caseStudyTitle: CaseStudyTitle = () => undefined,
): BlockChange[] {
  const liveIndex = new Map(live.map((block, index) => [block.id, index]));
  const revisionIds = new Set(revision.map((block) => block.id));
  const stayed = longestCommon(
    live.map((block) => block.id).filter((id) => revisionIds.has(id)),
    revision.map((block) => block.id).filter((id) => liveIndex.has(id)),
  );

  const changes = revision.map((block, index): BlockChange => {
    const base = { id: block.id, type: block.type, index, block };
    const from = liveIndex.get(block.id);
    if (from === undefined) {
      return {
        ...base,
        kind: "added",
        fields: compare(null, block, caseStudyTitle),
      };
    }
    const before = live[from]!;
    const moved = stayed.has(block.id) ? {} : { from, to: index };
    if (canonical(before) !== canonical(block)) {
      return {
        ...base,
        ...moved,
        kind: "changed",
        fields: compare(before, block, caseStudyTitle),
      };
    }
    return { ...base, ...moved, kind: "from" in moved ? "moved" : "unchanged" };
  });

  const removed = live.flatMap((block, index): BlockChange[] =>
    revisionIds.has(block.id)
      ? []
      : [
          {
            id: block.id,
            type: block.type,
            index,
            kind: "removed",
            block,
            fields: compare(block, null, caseStudyTitle),
          },
        ],
  );

  return [...changes, ...removed];
}
