import { describe, expect, it } from "vitest";
import {
  caseStudyContent,
  caseStudyFormData,
  formFieldPath,
  caseStudyValues,
  diffCaseStudy,
  formatFigureValue,
  parseFigureValue,
  stackList,
  type CaseStudyContent,
} from "./fields";
import { FULL_CONTENT as fullContent, payloadOf } from "./fixtures";

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

const base = {
  title: "Plateforme ArchiLAN",
  seoTitle: "",
  slug: "plateforme-archilan",
  description: "Une description.",
  client: "",
  period: "",
  role: "",
  summary: "Un résumé.",
  body: "# Corps",
  stack: "",
  coverMediaId: "",
  coverAlt: "",
};

describe("figure value", () => {
  it("figure value accepts decimal comma", () => {
    expect(parseFigureValue("86,84")).toBe(86.84);
    expect(parseFigureValue(" 12 ")).toBe(12);
    expect(parseFigureValue("-0,5")).toBe(-0.5);
    expect(parseFigureValue("1 000")).toBe(1000);

    const content = caseStudyContent(
      form({
        ...base,
        "figures.0.value": "86,84",
        "figures.0.unit": "%",
        "figures.0.label": "Couverture",
        "figures.0.asOf": "2026-11-30",
        "figures.0.sourceUrl": "",
      }),
    );

    expect(content.figures).toEqual([
      {
        value: 86.84,
        unit: "%",
        approximate: false,
        label: "Couverture",
        asOf: "2026-11-30",
        sourceUrl: null,
      },
    ]);
  });

  it("sends a non-numeric value as typed, for the API to refuse", () => {
    expect(parseFigureValue("beaucoup")).toBe("beaucoup");
    expect(parseFigureValue("")).toBe("");
    expect(parseFigureValue("1,2,3")).toBe("1,2,3");
  });

  it("formats a number with a decimal comma for the field", () => {
    expect(formatFigureValue(86.84)).toBe("86,84");
    expect(formatFigureValue(-1200)).toBe("-1200");
  });

  it("drops a figure whose fields are all empty, keeps the order of indexes", () => {
    const content = caseStudyContent(
      form({
        ...base,
        "figures.1.value": "3",
        "figures.1.label": "Deuxième",
        "figures.1.asOf": "2026-01-01",
        "figures.1.approximate": "on",
        "figures.0.value": "",
        "figures.0.unit": "",
        "figures.0.label": "",
        "figures.0.asOf": "",
        "figures.0.sourceUrl": "",
        "figures.2.value": "1",
        "figures.2.label": "Troisième",
        "figures.2.asOf": "2026-01-02",
      }),
    );

    expect(content.figures.map((figure) => figure.label)).toEqual([
      "Deuxième",
      "Troisième",
    ]);
    expect(content.figures[0]?.approximate).toBe(true);
  });
});

describe("stack", () => {
  it("stack textarea maps to list", () => {
    expect(stackList("PHP 8.4\r\n  Next.js \n\n\r\nPostgreSQL\n")).toEqual([
      "PHP 8.4",
      "Next.js",
      "PostgreSQL",
    ]);
    expect(stackList("")).toEqual([]);
    expect(caseStudyContent(form({ ...base, stack: "A\r\nB" })).stack).toEqual([
      "A",
      "B",
    ]);
  });
});

describe("caseStudyContent", () => {
  it("empty optional fields become null, blank links are dropped", () => {
    const content = caseStudyContent(
      form({
        ...base,
        "links.0.label": "Le site",
        "links.0.href": "https://archilan.fr",
        "links.1.label": " ",
        "links.1.href": "",
      }),
    );

    expect(content).toMatchObject({
      seoTitle: null,
      client: null,
      period: null,
      role: null,
      coverMediaId: null,
      coverAlt: null,
      stack: [],
      figures: [],
      links: [{ label: "Le site", href: "https://archilan.fr" }],
    });
  });

  it("round trip: the values of a full case study give back its content", () => {
    const values = caseStudyValues(
      {
        content: fullContent,
        status: "draft",
        pendingRevision: null,
      },
      "owner",
    );
    const data = new FormData();
    for (const [key, value] of Object.entries(values)) {
      if (typeof value === "string") data.set(key, value);
    }
    values.figures.forEach((figure, index) => {
      for (const [key, value] of Object.entries(figure)) {
        if (key === "approximate") {
          if (value) data.set(`figures.${index}.approximate`, "on");
        } else {
          data.set(`figures.${index}.${key}`, String(value));
        }
      }
    });
    values.links.forEach((link, index) => {
      data.set(`links.${index}.label`, link.label);
      data.set(`links.${index}.href`, link.href);
    });

    expect(caseStudyContent(data)).toEqual(payloadOf(fullContent));
  });
});

describe("violation indexes", () => {
  const withBlankMiddle = form({
    ...base,
    "figures.0.value": "1",
    "figures.0.label": "Premier",
    "figures.0.asOf": "2026-01-01",
    "figures.1.value": "",
    "figures.1.label": "",
    "figures.1.asOf": "",
    "figures.2.value": "3",
    "figures.2.label": "Troisième",
    "figures.2.asOf": "2099-01-01",
    "links.0.label": "",
    "links.0.href": "",
    "links.1.label": "Le site",
    "links.1.href": "ftp://x",
  });

  it("keeps the form index of each item sent", () => {
    const { content, kept } = caseStudyFormData(withBlankMiddle);
    expect(content.figures.map((figure) => figure.label)).toEqual([
      "Premier",
      "Troisième",
    ]);
    expect(kept).toEqual({ figures: [0, 2], links: [1] });
  });

  it("maps an API index back to the fieldset it came from", () => {
    const { kept } = caseStudyFormData(withBlankMiddle);
    expect(formFieldPath("figures[1].asOf", kept)).toBe("figures[2].asOf");
    expect(formFieldPath("figures[0].value", kept)).toBe("figures[0].value");
    expect(formFieldPath("links[0].href", kept)).toBe("links[1].href");
    expect(formFieldPath("stack[3]", kept)).toBe("stack[3]");
    expect(formFieldPath("title", kept)).toBe("title");
    // Index hors de ce qui a ete envoye : laisse tel quel.
    expect(formFieldPath("figures[5].label", kept)).toBe("figures[5].label");
  });
});

describe("caseStudyValues", () => {
  it("the agent edits the pending revision of a published case study", () => {
    const revision = { ...fullContent, title: "Proposé" };
    const view = {
      content: fullContent,
      status: "published" as const,
      pendingRevision: { content: revision },
    };
    expect(caseStudyValues(view, "agent").title).toBe("Proposé");
    expect(caseStudyValues(view, "owner").title).toBe(fullContent.title);
  });
});

describe("diffCaseStudy", () => {
  it("compares lists line by line, with the form labels, changed first", () => {
    const revision: CaseStudyContent = {
      ...fullContent,
      stack: ["PHP 8.4", "Next.js 16", "PostgreSQL"],
      figures: [{ ...fullContent.figures[0]!, value: 90 }],
    };

    const fields = diffCaseStudy(fullContent, revision);
    const changed = fields.filter((field) => field.kind === "changed");

    expect(changed.map((field) => field.label)).toEqual([
      "Stack (une technologie par ligne)",
      "Chiffres",
    ]);
    const figures = changed[1]?.parts ?? [];
    expect(figures.filter((part) => part.removed).map((p) => p.value)).toEqual(
      expect.arrayContaining([expect.stringContaining("86,84")]),
    );
    expect(changed[0]?.format).toBe("markdown");
  });

  it("compares the cover by its thumbnails", () => {
    const fields = diffCaseStudy(fullContent, {
      ...fullContent,
      coverMediaId: null,
      coverUrl: null,
    });
    const cover = fields.find((field) => field.label === "Image de couverture");
    expect(cover?.kind).toBe("changed");
    expect(cover?.cover).toEqual({
      before: { url: fullContent.coverUrl, alt: "Le tableau de bord" },
      after: null,
    });
  });

  it("lists every field once, unchanged ones too", () => {
    const fields = diffCaseStudy(fullContent, fullContent);
    expect(fields.every((field) => field.kind === "unchanged")).toBe(true);
    expect(fields.map((field) => field.label)).toEqual([
      "Titre",
      "Titre de référencement (optionnel)",
      "Slug",
      "Description",
      "Client",
      "Période",
      "Rôle",
      "Résumé",
      "Contenu (Markdown)",
      "Stack (une technologie par ligne)",
      "Chiffres",
      "Image de couverture",
      "Texte alternatif",
      "Liens",
    ]);
  });
});
