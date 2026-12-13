import { describe, expect, it } from "vitest";
import {
  addBlock,
  applyIntent,
  blockFormData,
  moveBlock,
  newBlock,
  removeBlock,
} from "./blockFormData";
import { BLOCK_TYPES } from "./blockLabels";
import type { Block } from "./types";

const A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";
const C = "0190a0b4-2f1e-7c3a-9b1d-00000000000c";
const STUDY = "0190a0b4-2f1e-7c3a-9b1d-0000000000ca";

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.append(key, value);
  return data;
}

function checklist(id: string, title: string): Block {
  return { id, type: "checklist", title, items: ["Un"], footnote: null };
}

describe("blockFormData", () => {
  it("blockFormData drops empty items and keeps order", () => {
    const content = blockFormData(
      form({
        seoTitle: "",
        description: "Ce que je fais.",
        // Ordre des cles volontairement melange : l'index fait foi.
        "blocks.1.id": B,
        "blocks.1.type": "faq",
        "blocks.1.title": "Questions",
        "blocks.1.items.2.question": "Troisième ?",
        "blocks.1.items.2.answer": "Oui.",
        "blocks.1.items.0.question": "Première ?",
        "blocks.1.items.0.answer": "Non.",
        "blocks.1.items.1.question": "  ",
        "blocks.1.items.1.answer": "",
        "blocks.1.items.3.question": "",
        "blocks.1.items.3.answer": "",
        "blocks.0.id": A,
        "blocks.0.type": "steps",
        "blocks.0.title": "Méthode",
        "blocks.0.numbered": "on",
        "blocks.0.items.0.label": "",
        "blocks.0.items.0.title": "Cadrer",
        "blocks.0.items.0.text": "On pose le cadre.",
        "blocks.0.items.1.label": "",
        "blocks.0.items.1.title": "",
        "blocks.0.items.1.text": "",
      }),
    );

    expect(content).toEqual({
      seoTitle: null,
      description: "Ce que je fais.",
      blocks: [
        {
          id: A,
          type: "steps",
          title: "Méthode",
          numbered: true,
          items: [{ label: null, title: "Cadrer", text: "On pose le cadre." }],
        },
        {
          id: B,
          type: "faq",
          title: "Questions",
          items: [
            { question: "Première ?", answer: "Non." },
            { question: "Troisième ?", answer: "Oui." },
          ],
        },
      ],
    });
  });

  it("rebuilds every block type in the shape the API accepts", () => {
    const content = blockFormData(
      form({
        seoTitle: "Accueil",
        description: "",
        "blocks.0.id": A,
        "blocks.0.type": "hero",
        "blocks.0.eyebrow": "",
        "blocks.0.title": "Titre",
        "blocks.0.lead": "Accroche",
        "blocks.0.primaryCta.label": "Voir l'offre",
        "blocks.0.primaryCta.href": "/offre",
        "blocks.0.secondaryCta.label": "",
        "blocks.0.secondaryCta.href": "",
        "blocks.0.portrait.mediaId": "",
        "blocks.0.portrait.alt": "",
        "blocks.0.bio": "",
        "blocks.1.id": B,
        "blocks.1.type": "case_study_highlight",
        "blocks.1.eyebrow": "",
        "blocks.1.caseStudyId": STUDY,
        "blocks.1.title": "",
        "blocks.1.intro": "",
        "blocks.1.quote": "",
        "blocks.1.checklist.title": "",
        "blocks.1.checklist.items.0": "",
        "blocks.1.checklist.footnote": "",
        "blocks.1.links.0.label": "Voir la preuve",
        "blocks.1.links.0.href": "#preuve",
        "blocks.1.links.1.label": "",
        "blocks.1.links.1.href": "",
        "blocks.2.id": C,
        "blocks.2.type": "cta",
        "blocks.2.title": "Parlons-en",
        "blocks.2.text": "",
        "blocks.2.button.label": "Écrire",
        "blocks.2.button.href": "mailto:jean@example.test",
        "blocks.2.secondary.label": "",
        "blocks.2.secondary.href": "",
      }),
    );

    expect(content.blocks).toEqual([
      {
        id: A,
        type: "hero",
        eyebrow: null,
        title: "Titre",
        lead: "Accroche",
        primaryCta: { label: "Voir l'offre", href: "/offre" },
        secondaryCta: null,
        portrait: null,
        bio: null,
      },
      {
        id: B,
        type: "case_study_highlight",
        eyebrow: null,
        caseStudyId: STUDY,
        title: null,
        intro: null,
        quote: null,
        checklist: null,
        links: [{ label: "Voir la preuve", href: "#preuve" }],
      },
      {
        id: C,
        type: "cta",
        title: "Parlons-en",
        text: null,
        button: { label: "Écrire", href: "mailto:jean@example.test" },
        secondary: null,
        // Case decochee : absente du formulaire.
        showAvailability: false,
      },
    ]);
  });

  it("keeps references, reviews, checklist and rich text fields", () => {
    const content = blockFormData(
      form({
        "blocks.0.id": A,
        "blocks.0.type": "references",
        "blocks.0.title": "Missions",
        "blocks.0.items.0.period": "2024",
        "blocks.0.items.0.title": "ArchiLAN",
        "blocks.0.items.0.text": "Plateforme.",
        "blocks.0.items.0.caseStudyId": "",
        "blocks.0.footnote": "",
        "blocks.1.id": B,
        "blocks.1.type": "reviews",
        "blocks.1.title": "Avis",
        "blocks.1.max": "4",
        "blocks.2.id": C,
        "blocks.2.type": "checklist",
        "blocks.2.title": "Points",
        "blocks.2.items.0": "Un",
        "blocks.2.items.1": " ",
        "blocks.2.items.2": "Deux",
        "blocks.2.footnote": "Note",
        "blocks.3.id": STUDY,
        "blocks.3.type": "rich_text",
        "blocks.3.title": "",
        "blocks.3.body": "Texte",
      }),
    );

    expect(content.seoTitle).toBeNull();
    expect(content.description).toBe("");
    expect(content.blocks).toEqual([
      {
        id: A,
        type: "references",
        title: "Missions",
        items: [
          {
            period: "2024",
            title: "ArchiLAN",
            text: "Plateforme.",
            caseStudyId: null,
          },
        ],
        footnote: null,
      },
      { id: B, type: "reviews", title: "Avis", max: 4 },
      {
        id: C,
        type: "checklist",
        title: "Points",
        items: ["Un", "Deux"],
        footnote: "Note",
      },
      { id: STUDY, type: "rich_text", title: null, body: "Texte" },
    ]);
  });

  it("normalises the CRLF line endings browsers submit for textareas", () => {
    const content = blockFormData(
      form({
        seoTitle: "Titre\r\nSEO",
        description: "Une\r\ndescription",
        "blocks.0.id": A,
        "blocks.0.type": "rich_text",
        "blocks.0.title": "",
        "blocks.0.body": "# Titre\r\n\r\nParagraphe.\rFin",
        "blocks.1.id": B,
        "blocks.1.type": "faq",
        "blocks.1.title": "Q",
        "blocks.1.items.0.question": "Quand ?",
        "blocks.1.items.0.answer": "Bientôt.\r\n\r\nVraiment.",
      }),
    );

    expect(content.seoTitle).toBe("Titre\nSEO");
    expect(content.description).toBe("Une\ndescription");
    expect(content.blocks[0]).toMatchObject({
      body: "# Titre\n\nParagraphe.\nFin",
    });
    expect(content.blocks[1]).toMatchObject({
      items: [{ question: "Quand ?", answer: "Bientôt.\n\nVraiment." }],
    });
  });

  it("ignores a block of unknown type rather than inventing its fields", () => {
    const content = blockFormData(
      form({ "blocks.0.id": A, "blocks.0.type": "carousel" }),
    );
    expect(content.blocks).toEqual([]);
  });
});

describe("block list operations", () => {
  const blocks = [checklist(A, "a"), checklist(B, "b"), checklist(C, "c")];

  it("move up swaps with previous and keeps ids", () => {
    const moved = moveBlock(blocks, 1, -1);
    expect(moved.map((block) => block.id)).toEqual([B, A, C]);
    expect(moved[0]).toEqual(blocks[1]);
    // L'original n'est pas modifie.
    expect(blocks.map((block) => block.id)).toEqual([A, B, C]);
  });

  it("move down swaps with next; moving past an end changes nothing", () => {
    expect(moveBlock(blocks, 1, 1).map((block) => block.id)).toEqual([A, C, B]);
    expect(moveBlock(blocks, 0, -1).map((block) => block.id)).toEqual([
      A,
      B,
      C,
    ]);
    expect(moveBlock(blocks, 2, 1).map((block) => block.id)).toEqual([A, B, C]);
  });

  it("removes a block by index", () => {
    expect(removeBlock(blocks, 1).map((block) => block.id)).toEqual([A, C]);
  });

  it("adds a block at the end, an accroche at the top", () => {
    const NEW = "0190a0b4-2f1e-7c3a-9b1d-0000000000ff";
    expect(addBlock(blocks, "faq", NEW).map((block) => block.id)).toEqual([
      A,
      B,
      C,
      NEW,
    ]);
    expect(addBlock(blocks, "hero", NEW).map((block) => block.id)).toEqual([
      NEW,
      A,
      B,
      C,
    ]);
  });

  it("creates an empty block of every type, with its id and type", () => {
    for (const type of BLOCK_TYPES) {
      expect(newBlock(type, A)).toMatchObject({ id: A, type });
    }
    expect(newBlock("reviews", A)).toEqual({
      id: A,
      type: "reviews",
      title: "",
      max: 3,
    });
  });

  it("applies the button intent", () => {
    const NEW = "0190a0b4-2f1e-7c3a-9b1d-0000000000ff";
    const ids = (list: Block[]) => list.map((block) => block.id);
    expect(ids(applyIntent(blocks, "up:2", "faq", NEW))).toEqual([A, C, B]);
    expect(ids(applyIntent(blocks, "down:0", "faq", NEW))).toEqual([B, A, C]);
    expect(ids(applyIntent(blocks, "delete:0", "faq", NEW))).toEqual([B, C]);
    expect(ids(applyIntent(blocks, "add", "faq", NEW))).toEqual([A, B, C, NEW]);
    expect(ids(applyIntent(blocks, "save", "faq", NEW))).toEqual([A, B, C]);
    // Index hors liste ou type inconnu : rien ne change.
    expect(ids(applyIntent(blocks, "delete:9", "faq", NEW))).toEqual([A, B, C]);
    expect(ids(applyIntent(blocks, "add", "carousel", NEW))).toEqual([A, B, C]);
  });

  it("reads key figures: comma decimals, spaces, raw text, flags, empty items", () => {
    const content = blockFormData(
      form({
        "blocks.0.id": A,
        "blocks.0.type": "key_figures",
        "blocks.0.eyebrow": "",
        "blocks.0.title": "En chiffres",
        "blocks.0.footnote": "",
        "blocks.0.items.0.value": "86,84",
        "blocks.0.items.0.unit": "%",
        "blocks.0.items.0.label": "Couverture",
        "blocks.0.items.0.approximate": "on",
        "blocks.0.items.1.value": "-0,5",
        "blocks.0.items.1.unit": "",
        "blocks.0.items.1.label": "Écart",
        "blocks.0.items.2.value": "1 000",
        "blocks.0.items.2.unit": "",
        "blocks.0.items.2.label": "Tests",
        "blocks.0.items.3.value": "beaucoup",
        "blocks.0.items.3.unit": "",
        "blocks.0.items.3.label": "Divers",
        "blocks.0.items.4.value": "",
        "blocks.0.items.4.unit": "",
        "blocks.0.items.4.label": "",
      }),
    );

    expect(content.blocks).toEqual([
      {
        id: A,
        type: "key_figures",
        eyebrow: null,
        title: "En chiffres",
        footnote: null,
        items: [
          { value: 86.84, unit: "%", label: "Couverture", approximate: true },
          { value: -0.5, unit: null, label: "Écart", approximate: false },
          { value: 1000, unit: null, label: "Tests", approximate: false },
          {
            value: "beaucoup",
            unit: null,
            label: "Divers",
            approximate: false,
          },
        ],
      },
    ]);
  });
});
