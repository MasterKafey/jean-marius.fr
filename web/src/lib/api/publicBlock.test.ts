import { describe, expect, it } from "vitest";
import type { components } from "./schema";

type PublicBlock = components["schemas"]["PublicBlock"];

/**
 * Le contrat decrit PublicBlock comme un oneOf discrimine par `type` : le
 * client genere doit permettre de restreindre le bloc sur ce champ, et le
 * `never` final echoue a la compilation (pnpm typecheck) si un type manque.
 */
function summarize(block: PublicBlock): string {
  switch (block.type) {
    case "hero":
      return block.portrait?.url ?? block.title;
    case "rich_text":
      return block.body;
    case "steps":
      return block.items.map((item) => item.title).join(", ");
    case "case_study_highlight":
      return `${block.caseStudy.slug} ${block.caseStudy.asOf ?? "sans date"}`;
    case "checklist":
      return block.items.join(", ");
    case "references":
      return block.items.map((item) => item.caseStudySlug ?? "-").join(", ");
    case "reviews":
      return block.reviews.map((review) => review.sourceUrl).join(", ");
    case "faq":
      return block.items.map((item) => item.question).join(", ");
    case "cta":
      return block.button.href;
    case "key_figures":
      return block.items.map((item) => item.label).join(", ");
    default: {
      const unknown: never = block;
      return unknown;
    }
  }
}

describe("PublicBlock", () => {
  it("narrows on the type field", () => {
    const blocks: PublicBlock[] = [
      {
        id: "00000000-0000-4000-8000-000000000001",
        type: "case_study_highlight",
        eyebrow: null,
        title: null,
        intro: null,
        quote: null,
        checklist: null,
        links: [],
        caseStudy: {
          slug: "plateforme-archilan",
          title: "Plateforme ArchiLAN",
          summary: "Un résumé.",
          cover: null,
          figures: [],
          asOf: null,
        },
      },
      {
        id: "00000000-0000-4000-8000-000000000002",
        type: "references",
        title: "Références",
        items: [
          {
            period: null,
            title: "Mission",
            text: "Texte.",
            caseStudySlug: null,
          },
        ],
        footnote: null,
      },
    ];

    expect(blocks.map(summarize)).toEqual([
      "plateforme-archilan sans date",
      "-",
    ]);
  });
});
