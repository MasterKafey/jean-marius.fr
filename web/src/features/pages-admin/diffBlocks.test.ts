import { describe, expect, it } from "vitest";
import { blockFields, diffBlocks } from "./diffBlocks";
import type { Block } from "./types";

const A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";
const C = "0190a0b4-2f1e-7c3a-9b1d-00000000000c";
const D = "0190a0b4-2f1e-7c3a-9b1d-00000000000d";
const E = "0190a0b4-2f1e-7c3a-9b1d-00000000000e";

function points(id: string, title: string, items = ["Un"]): Block {
  return { id, type: "checklist", title, items, footnote: null };
}

function summary(changes: ReturnType<typeof diffBlocks>) {
  return changes.map(({ id, kind, index, from, to }) => ({
    id,
    kind,
    index,
    ...(from === undefined ? {} : { from, to }),
  }));
}

describe("diffBlocks", () => {
  it("diffBlocks detects added, removed, moved and changed", () => {
    const live = [
      points(A, "a"),
      points(B, "b"),
      points(C, "c"),
      points(D, "d"),
    ];
    const revision = [
      points(B, "b modifié"),
      points(C, "c"),
      points(A, "a"),
      points(E, "e"),
    ];

    const changes = diffBlocks(live, revision);

    expect(summary(changes)).toEqual([
      { id: B, kind: "changed", index: 0 },
      { id: C, kind: "unchanged", index: 1 },
      { id: A, kind: "moved", index: 2, from: 0, to: 2 },
      { id: E, kind: "added", index: 3 },
      { id: D, kind: "removed", index: 3 },
    ]);
    const title = changes[0]?.fields?.find((field) => field.field === "title");
    expect(title).toMatchObject({ kind: "changed", label: "Titre" });
    expect(title?.parts).toContainEqual({ value: " modifié", added: true });
    expect(changes[1]?.fields).toBeUndefined();
  });

  it("reports a block both moved and changed as changed, with from and to", () => {
    const live = [points(A, "a"), points(B, "b"), points(C, "c")];
    const revision = [points(B, "b"), points(C, "c"), points(A, "a bis")];

    expect(summary(diffBlocks(live, revision))).toEqual([
      { id: B, kind: "unchanged", index: 0 },
      { id: C, kind: "unchanged", index: 1 },
      { id: A, kind: "changed", index: 2, from: 0, to: 2 },
    ]);
  });

  it("a swap may report a single moved block, matched by id", () => {
    const changes = diffBlocks(
      [points(A, "a"), points(B, "b")],
      [points(B, "b"), points(A, "a")],
    );

    expect(changes.map((change) => change.id)).toEqual([B, A]);
    expect(changes.filter((change) => change.kind === "moved")).toHaveLength(1);
    expect(
      changes.every((change) => ["moved", "unchanged"].includes(change.kind)),
    ).toBe(true);
  });

  it("shows an added block as all added, a removed one as all removed", () => {
    const [added, removed] = diffBlocks([points(A, "a")], [points(B, "b")]);

    expect(added).toMatchObject({ id: B, kind: "added" });
    expect(added?.fields?.find((f) => f.field === "title")?.parts).toEqual([
      { value: "b", added: true },
    ]);
    expect(removed).toMatchObject({ id: A, kind: "removed" });
    expect(removed?.fields?.find((f) => f.field === "items.0")).toMatchObject({
      label: "Point 1",
      parts: [{ value: "Un", removed: true }],
    });
  });

  it("is insensitive to the order of JSON keys", () => {
    const block = points(A, "a");
    const reordered = Object.fromEntries(
      Object.entries(block).reverse(),
    ) as Block;
    expect(diffBlocks([block], [reordered])[0]?.kind).toBe("unchanged");
  });
});

describe("blockFields", () => {
  it("flattens a block into labelled text fields", () => {
    const fields = blockFields(
      {
        id: A,
        type: "steps",
        title: "Méthode",
        numbered: true,
        items: [{ label: null, title: "Cadrer", text: "Texte" }],
      },
      () => undefined,
    );

    expect(fields.descriptors.map((field) => field.label)).toEqual([
      "Titre",
      "Étapes numérotées",
      "Étape 1 : Repère (optionnel)",
      "Étape 1 : Titre de l'étape",
      "Étape 1 : Texte",
    ]);
    expect(fields.values).toMatchObject({
      title: "Méthode",
      numbered: "Oui",
      "items.0.label": "",
      "items.0.title": "Cadrer",
    });
  });

  it("names the case study rather than showing its id; Markdown is compared by line", () => {
    const fields = blockFields(
      {
        id: A,
        type: "case_study_highlight",
        eyebrow: null,
        caseStudyId: C,
        title: null,
        intro: "Intro",
        quote: null,
        checklist: null,
        links: [],
      },
      (id) => (id === C ? "ArchiLAN (Publié)" : undefined),
    );

    expect(fields.values.caseStudyId).toBe("ArchiLAN (Publié)");
    expect(
      fields.descriptors.find((field) => field.key === "intro")?.kind,
    ).toBe("markdown");
  });

  it("reports a changed figure value under « Valeur »", () => {
    const figures = (value: number): Block => ({
      id: A,
      type: "key_figures",
      eyebrow: null,
      title: null,
      footnote: null,
      items: [{ value, unit: "%", label: "Couverture", approximate: false }],
    });
    const [change] = diffBlocks([figures(80)], [figures(86.84)]);
    const field = change?.fields?.find((f) => f.field === "items.0.value");
    expect(change?.kind).toBe("changed");
    expect(field).toMatchObject({
      kind: "changed",
      label: "Chiffre 1 : Valeur",
    });
  });
});
