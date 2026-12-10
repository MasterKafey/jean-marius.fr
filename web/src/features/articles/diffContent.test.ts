import { describe, expect, it } from "vitest";
import {
  bodyLines,
  bodySegments,
  diffContent,
  ensureMarked,
  revealWhitespace,
  safeMediaUrl,
  splitTrailingBlanks,
  unchangedLinesLabel,
  type ContentView,
  type FieldDiff,
} from "./diffContent";
import { ARTICLE_FIELDS, type ArticleField } from "./messages";

const MISSIONS = "0190a0b4-2f1e-7c3a-9b1d-000000000001";
const ARCHI = "0190a0b4-2f1e-7c3a-9b1d-000000000002";
const MEDIA_A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const MEDIA_B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";

const categories = [
  { id: MISSIONS, name: "Missions" },
  { id: ARCHI, name: "Architecture" },
];

function content(overrides: Partial<ContentView> = {}): ContentView {
  return {
    title: "Industrialiser le code assisté",
    seoTitle: null,
    slug: "industrialiser",
    description: "Une description.",
    body: "# Titre\n\nPremier paragraphe.\n",
    categoryId: MISSIONS,
    coverMediaId: null,
    coverAlt: null,
    coverUrl: null,
    ...overrides,
  };
}

describe("diffContent", () => {
  it("diffContent marks only changed fields", () => {
    const result = diffContent(
      content(),
      content({ title: "Industrialiser le code généré" }),
      categories,
    );

    const changed = result.filter((field) => field.kind === "changed");
    expect(changed.map((field) => field.field)).toEqual(["title"]);
    expect(changed[0]?.label).toBe("Titre");
    expect(changed[0]?.parts).toEqual([
      { value: "Industrialiser le code " },
      { value: "assisté", removed: true },
      { value: "généré", added: true },
    ]);
    expect(
      result.filter((field) => field.kind === "unchanged").map((f) => f.field),
    ).toEqual([
      "seoTitle",
      "slug",
      "description",
      "categoryId",
      "coverMediaId",
      "coverAlt",
      "body",
    ]);
  });

  it("lists changed fields first in content order, then unchanged ones, with the form labels", () => {
    const result = diffContent(
      content(),
      content({ body: "autre\n", slug: "autre-slug", coverAlt: "Un schéma" }),
      categories,
    );

    expect(
      result.map((field) => [field.field, field.kind, field.label]),
    ).toEqual([
      ["slug", "changed", "Slug"],
      ["coverAlt", "changed", "Texte alternatif"],
      ["body", "changed", "Contenu (Markdown)"],
      ["title", "unchanged", "Titre"],
      ["seoTitle", "unchanged", "Titre de référencement (optionnel)"],
      ["description", "unchanged", "Description"],
      ["categoryId", "unchanged", "Catégorie"],
      ["coverMediaId", "unchanged", "Image de couverture"],
    ]);
  });

  it("body diff is line based", () => {
    const [body] = diffContent(
      content({ body: "un\ndeux\ntrois\n" }),
      content({ body: "un\nDEUX bis\ntrois\n" }),
      categories,
    );

    expect(body?.field).toBe("body");
    expect(body?.parts).toEqual([
      { value: "un\n" },
      { value: "deux\n", removed: true },
      { value: "DEUX bis\n", added: true },
      { value: "trois\n" },
    ]);
  });

  it("treats a missing optional text as empty: null and empty agree", () => {
    const result = diffContent(
      content({ seoTitle: null }),
      content({ seoTitle: "SEO" }),
      categories,
    );
    expect(result[0]).toMatchObject({
      field: "seoTitle",
      kind: "changed",
      parts: [{ value: "SEO", added: true }],
    });
  });

  it("shows category names, not ids", () => {
    const [category] = diffContent(
      content({ categoryId: MISSIONS }),
      content({ categoryId: ARCHI }),
      categories,
    );

    expect(category).toMatchObject({ field: "categoryId", kind: "changed" });
    expect(category?.parts).toEqual([
      { value: "Missions", removed: true },
      { value: " → " },
      { value: "Architecture", added: true },
    ]);
    expect(JSON.stringify(category)).not.toContain(ARCHI);
  });

  it("names a missing category « Aucune catégorie »", () => {
    const [category] = diffContent(
      content({ categoryId: null }),
      content({ categoryId: MISSIONS }),
      categories,
    );
    expect(category?.parts).toEqual([
      { value: "Aucune catégorie", removed: true },
      { value: " → " },
      { value: "Missions", added: true },
    ]);
  });

  it("gives both cover thumbnails, old and new, compared by media id", () => {
    const [cover] = diffContent(
      content({
        coverMediaId: MEDIA_A,
        coverUrl: "/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png",
        coverAlt: "Avant",
      }),
      content({
        coverMediaId: MEDIA_B,
        coverUrl: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
        coverAlt: "Avant",
      }),
      categories,
    );

    expect(cover).toMatchObject({
      field: "coverMediaId",
      kind: "changed",
      label: "Image de couverture",
      cover: {
        before: {
          url: "/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png",
          alt: "Avant",
        },
        after: {
          url: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
          alt: "Avant",
        },
      },
    });
  });

  it("gives no thumbnail when there is no cover", () => {
    const [cover] = diffContent(
      content(),
      content({
        coverMediaId: MEDIA_B,
        coverUrl: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
      }),
      categories,
    );
    expect(cover?.cover).toEqual({
      before: null,
      after: { url: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png", alt: "" },
    });
  });

  it("agrees with the API changedFields on a sample", () => {
    const live = content({
      coverMediaId: MEDIA_A,
      coverUrl: "/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png",
      coverAlt: "Un schéma",
    });
    const revision = content({
      title: "Nouveau titre",
      description: "Une autre description.",
      categoryId: ARCHI,
      coverMediaId: MEDIA_B,
      coverUrl: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
      coverAlt: "Un schéma",
      body: "# Titre\n\nSecond paragraphe.\n",
    });
    // Ce que l'API renvoie pour ce couple (PendingRevisionView.changedFields, ordre alphabetique).
    const apiChangedFields = [
      "body",
      "categoryId",
      "coverMediaId",
      "description",
      "title",
    ];

    const changed = diffContent(live, revision, categories)
      .filter((field) => field.kind === "changed")
      .map((field) => field.field);

    expect([...changed].sort()).toEqual(apiChangedFields);
  });
});

/** Un changement visible : au moins un morceau marque, ou deux miniatures differentes. */
function shows(field: FieldDiff | undefined): boolean {
  if (field?.cover) {
    return (
      JSON.stringify(field.cover.before) !== JSON.stringify(field.cover.after)
    );
  }
  return (field?.parts ?? []).some((part) => part.added || part.removed);
}

describe("every changed field is visibly marked", () => {
  const COVER = "/media/cccccccccccccccccccccccccccccccc.webp";
  // Une modification par champ, une a la fois ; l'API listerait exactement ce champ.
  const oneChange: Record<ArticleField, Partial<ContentView>> = {
    title: { title: "Autre titre" },
    seoTitle: { seoTitle: "Titre SEO" },
    slug: { slug: "autre-slug" },
    description: { description: "Une  description." },
    categoryId: { categoryId: ARCHI },
    coverMediaId: { coverMediaId: MEDIA_B, coverUrl: COVER },
    coverAlt: { coverAlt: "Un schéma" },
    body: { body: "# Titre\n\nPremier paragraphe. \n" },
  };

  it.each(ARTICLE_FIELDS.map((field) => [field] as const))(
    "%s: changed alone, agrees with the API changedFields, and shows a mark",
    (field) => {
      const result = diffContent(
        content(),
        content(oneChange[field]),
        categories,
      );
      const changed = result.filter((f) => f.kind === "changed");

      expect(changed.map((f) => f.field)).toEqual([field]);
      expect(shows(changed[0])).toBe(true);
    },
  );

  it.each([
    ["NBSP", "Industrialiser le code assisté"],
    ["narrow NBSP", "Industrialiser le code assisté"],
    ["double space", "Industrialiser le  code assisté"],
    ["tab", "Industrialiser le\tcode assisté"],
    ["trailing space", "Industrialiser le code assisté "],
  ])("a whitespace-only change (%s) is marked", (_name, title) => {
    const [field] = diffContent(content(), content({ title }), categories);

    expect(field).toMatchObject({ field: "title", kind: "changed" });
    expect(shows(field)).toBe(true);
  });

  it("falls back to the whole old value removed and the new one added when the diff marks nothing", () => {
    expect(ensureMarked([{ value: "le code" }], "le code", "le code")).toEqual([
      { value: "le code", removed: true },
      { value: "le code", added: true },
    ]);
    // Un diff deja marque est garde tel quel.
    const parts = [{ value: "a" }, { value: "b", added: true }];
    expect(ensureMarked(parts, "a", "ab")).toBe(parts);
    // Ligne de fin CRLF contre LF : bien un changement visible.
    const [body] = diffContent(
      content({ body: "un\r\ndeux" }),
      content({ body: "un\ndeux" }),
      categories,
    );
    expect(shows(body)).toBe(true);
  });
});

describe("revealWhitespace", () => {
  it("shows NBSP, narrow NBSP and tab with a marker and spoken text", () => {
    expect(revealWhitespace("a b c\td")).toEqual([
      { text: "a" },
      { marker: "⍽", spoken: "espace insécable" },
      { text: "b" },
      { marker: "⍽", spoken: "espace fine insécable" },
      { text: "c" },
      { marker: "→", spoken: "tabulation" },
      { text: "d" },
    ]);
  });

  it("shows a run of spaces, but leaves a single word space alone", () => {
    expect(revealWhitespace("a  b c")).toEqual([
      { text: "a" },
      { marker: "··", spoken: "2 espaces" },
      { text: "b" },
      { text: " " },
      { text: "c" },
    ]);
  });

  it("shows every space when asked (blank-only part, end of line)", () => {
    expect(revealWhitespace(" ", true)).toEqual([
      { marker: "·", spoken: "espace" },
    ]);
  });

  it("splits trailing blanks off a line", () => {
    expect(splitTrailingBlanks("texte \t")).toEqual(["texte", " \t"]);
    expect(splitTrailingBlanks("texte")).toEqual(["texte", ""]);
  });
});

describe("cover edge cases", () => {
  it("says the image is missing when a media id has no URL", () => {
    const [cover] = diffContent(
      content(),
      content({ coverMediaId: MEDIA_B, coverUrl: null }),
      categories,
    );
    expect(cover?.cover?.after).toEqual({ url: null, alt: "" });
  });

  it.each([
    ["/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png", true],
    ["/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg", true],
    ["/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.webp", true],
    ["/media/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.svg", false],
    ["/media/../aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png", false],
    ["https://evil.example/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png", false],
    ["javascript:alert(1)", false],
  ])("only lets /media files through as a src: %s", (url, ok) => {
    expect(safeMediaUrl(url)).toBe(ok ? url : null);
  });
});

describe("bodyLines and bodySegments", () => {
  const lines = (count: number, prefix = "ligne") =>
    Array.from({ length: count }, (_, i) => `${prefix} ${i + 1}`);

  it("splits diff parts into lines, without a phantom last line", () => {
    expect(
      bodyLines([
        { value: "un\ndeux\n" },
        { value: "trois\n", removed: true },
        { value: "TROIS", added: true },
      ]),
    ).toEqual([
      { kind: "unchanged", text: "un" },
      { kind: "unchanged", text: "deux" },
      { kind: "removed", text: "trois" },
      { kind: "added", text: "TROIS" },
    ]);
  });

  it("keeps 3 lines of context around a change and collapses the rest", () => {
    const before = lines(20);
    const after = [...before];
    after[9] = "ligne 10 modifiée";
    const [body] = diffContent(
      content({ body: `${before.join("\n")}\n` }),
      content({ body: `${after.join("\n")}\n` }),
      categories,
    );

    const segments = bodySegments(bodyLines(body?.parts ?? []));

    expect(segments.map((s) => [s.kind, s.lines.length])).toEqual([
      ["collapsed", 6],
      ["lines", 8],
      ["collapsed", 7],
    ]);
    const shown = segments[1]?.lines ?? [];
    expect(shown[0]).toEqual({ kind: "unchanged", text: "ligne 7" });
    expect(shown.map((line) => line.kind)).toEqual([
      "unchanged",
      "unchanged",
      "unchanged",
      "removed",
      "added",
      "unchanged",
      "unchanged",
      "unchanged",
    ]);
  });

  it("joins two changes whose contexts touch into one hunk", () => {
    const before = lines(12);
    const after = [...before];
    after[2] = "x";
    after[8] = "y";
    const segments = bodySegments(
      bodyLines(
        diffContent(
          content({ body: `${before.join("\n")}\n` }),
          content({ body: `${after.join("\n")}\n` }),
          categories,
        )[0]?.parts ?? [],
      ),
    );

    expect(segments.map((s) => s.kind)).toEqual(["lines"]);
  });

  it("collapses nothing in a short body", () => {
    expect(
      bodySegments([
        { kind: "removed", text: "a" },
        { kind: "added", text: "b" },
      ]).map((s) => s.kind),
    ).toEqual(["lines"]);
  });

  it("shows a gap of one unchanged line instead of collapsing it", () => {
    const line = (text: string) => ({ kind: "unchanged" as const, text });
    const changedAt = (index: number, count: number) =>
      Array.from({ length: count }, (_, i) =>
        i === index ? { kind: "added" as const, text: "x" } : line(`l${i}`),
      );

    // Changements aux lignes 0 et 8 : contexte 1-3 et 5-7, la ligne 4 seule entre les deux.
    const both = changedAt(0, 12);
    both[8] = { kind: "added", text: "y" };
    expect(bodySegments(both).map((s) => [s.kind, s.lines.length])).toEqual([
      ["lines", 12],
    ]);

    // Une seule ligne avant le contexte, au debut du corps : montree aussi.
    expect(
      bodySegments(changedAt(4, 5)).map((s) => [s.kind, s.lines.length]),
    ).toEqual([["lines", 5]]);

    // Deux lignes : repliees.
    expect(
      bodySegments(changedAt(5, 6)).map((s) => [s.kind, s.lines.length]),
    ).toEqual([
      ["collapsed", 2],
      ["lines", 4],
    ]);
  });

  it("labels a collapsed run in French, singular and plural", () => {
    expect(unchangedLinesLabel(1)).toBe("1 ligne inchangée");
    expect(unchangedLinesLabel(12)).toBe("12 lignes inchangées");
  });
});
