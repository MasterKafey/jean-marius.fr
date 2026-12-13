// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { BlockList } from "./BlockList";
import {
  checklist,
  cta,
  faq,
  hero,
  highlight,
  keyFigures,
  references,
  reviews,
  richText,
  steps,
} from "./fixtures";
import type { PublicBlock } from "./getPage";
import type { Availability } from "./blocks/AvailabilityLine";

afterEach(cleanup);

const NNBSP = " ";

const AVAILABLE: Availability = { label: "Disponible", status: "available" };

function renderBlocks(
  blocks: PublicBlock[],
  availability: Availability | null = null,
) {
  return render(
    <BlockList blocks={blocks} label="Offre" availability={availability} />,
  );
}

describe("BlockList", () => {
  it("renders one h1 from hero and h2 for block titles", () => {
    renderBlocks([
      hero(),
      steps(),
      highlight(),
      checklist(),
      references(),
      reviews(),
      faq(),
      cta(),
    ]);
    const h1s = screen.getAllByRole("heading", { level: 1 });
    expect(h1s).toHaveLength(1);
    expect(h1s[0]).toHaveTextContent(
      "J'installe l'ingénierie assistée par agents.",
    );
    expect(
      screen.getAllByRole("heading", { level: 2 }).map((h) => h.textContent),
    ).toEqual([
      "Comment on travaille",
      "archilan.fr : seul, avec des agents",
      "Ce que vous obtenez",
      "Références",
      "Ce qu'en disent ceux qui ont travaillé avec moi",
      "Questions fréquentes",
      "Commencez par un audit court",
    ]);
    // Titres d'elements en h3.
    expect(
      screen.getByRole("heading", { level: 3, name: "Audit court" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("heading", { level: 3, name: "Montelux, fintech" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("heading", {
        level: 3,
        name: "Travaillez-vous en remote ?",
      }),
    ).toBeInTheDocument();
  });

  it("labels each section by its heading, whose id derives from the block id", () => {
    const block = steps();
    renderBlocks([hero(), block]);
    const heading = screen.getByRole("heading", { level: 2 });
    expect(heading.id).toBe(`titre-${block.id}`);
    expect(
      screen.getByRole("region", { name: "Comment on travaille" }),
    ).toHaveAttribute("id", block.id);
  });

  it("without hero, renders the page label as a visually hidden h1", () => {
    renderBlocks([steps()]);
    const h1s = screen.getAllByRole("heading", { level: 1 });
    expect(h1s).toHaveLength(1);
    expect(h1s[0]).toHaveTextContent("Offre");
    expect(h1s[0]).toHaveClass("visually-hidden");
  });

  it("rich text headings start at h3", () => {
    const { container } = renderBlocks([hero(), richText()]);
    const section = within(screen.getByRole("region", { name: "Texte libre" }));
    expect(
      section.getByRole("heading", { level: 3, name: "Un titre" }),
    ).toBeInTheDocument();
    expect(
      section.getByRole("heading", { level: 3, name: "Un sous-titre" }),
    ).toBeInTheDocument();
    expect(container.querySelectorAll("h1")).toHaveLength(1);
    expect(screen.getAllByRole("heading", { level: 2 })).toHaveLength(1);
  });

  it("renders the hero with its eyebrow, lead, CTAs, portrait and bio", () => {
    renderBlocks([hero()]);
    expect(screen.getByText("Architecte et techlead")).toBeInTheDocument();
    expect(
      screen.getByText("Avec une qualité outillée et non promise."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Parlons de votre équipe" }),
    ).toHaveAttribute("href", "mailto:a@b.fr");
    expect(
      screen.getByRole("link", { name: "Voir la preuve" }),
    ).toHaveAttribute("href", "#preuve");
    expect(
      screen.getByRole("img", { name: "Portrait de Jean Marius" }),
    ).toHaveAttribute("src", "/media/0123456789abcdef0123456789abcdef.png");
    expect(screen.getByRole("link", { name: "À propos" })).toHaveAttribute(
      "href",
      "/a-propos",
    );
  });

  it("hero with a portrait signs with the portrait, the name, the bio and the availability", () => {
    renderBlocks([hero()], AVAILABLE);
    const portrait = screen.getByRole("img", {
      name: "Portrait de Jean Marius",
    });
    expect(portrait).toHaveAttribute("width", "44");
    expect(portrait).toHaveAttribute("height", "44");
    expect(screen.getByText("Jean Marius")).toBeInTheDocument();
    expect(screen.getByText(/Clermont-Ferrand, remote/)).toBeInTheDocument();
    expect(screen.getByText("Disponible")).toBeInTheDocument();
  });

  it("hero signature shows no availability when it is unknown", () => {
    renderBlocks([hero()], null);
    expect(
      screen.getByRole("img", { name: "Portrait de Jean Marius" }),
    ).toBeInTheDocument();
    expect(screen.getByText(/Clermont-Ferrand, remote/)).toBeInTheDocument();
    expect(screen.queryByText(/Disponible/)).toBeNull();
  });

  it("hero without a portrait has no signature image", () => {
    renderBlocks([hero({ portrait: null })], AVAILABLE);
    expect(screen.queryByRole("img")).toBeNull();
    expect(screen.queryByText("Disponible")).toBeNull();
  });

  it("key figures render a definition list with formatted values and the footnote", () => {
    renderBlocks([hero(), keyFigures()]);
    const section = within(
      screen.getByRole("region", {
        name: "Un projet mené seul, avec des agents",
      }),
    );
    expect(section.getByText("La preuve")).toBeInTheDocument();
    const terms = section.getAllByRole("term");
    expect(terms.map((t) => t.textContent)).toEqual([
      "lignes applicatives",
      "de couverture",
      "pull requests par mois",
      "releases",
    ]);
    expect(terms[0]!.closest("dl")).not.toBeNull();
    expect(
      section.getAllByRole("definition").map((d) => d.textContent),
    ).toEqual([`290${NNBSP}000`, `69${NNBSP}%`, `≈${NNBSP}170`, "124"]);
    expect(
      section.getByText("Mesuré sur les dépôts du projet."),
    ).toBeInTheDocument();
  });

  it("key figures keep the number whole and let the unit wrap on its own", () => {
    renderBlocks([
      hero(),
      keyFigures({
        items: [
          { value: 290000, unit: "requêtes", label: "a", approximate: true },
          { value: 12, unit: null, label: "b", approximate: false },
        ],
      }),
    ]);
    const [withUnit, bare] = screen.getAllByRole("definition");
    // Meme texte accessible qu'avant, mais nombre et unite dans deux boites.
    expect(withUnit!.textContent).toBe(
      `≈${NNBSP}290${NNBSP}000${NNBSP}requêtes`,
    );
    expect(Array.from(withUnit!.children).map((c) => c.textContent)).toEqual([
      `≈${NNBSP}290${NNBSP}000${NNBSP}`,
      "requêtes",
    ]);
    expect(bare!.textContent).toBe("12");
    expect(Array.from(bare!.children).map((c) => c.textContent)).toEqual([
      "12",
    ]);
  });

  it("key figures without title or eyebrow still render the figures", () => {
    renderBlocks([
      hero(),
      keyFigures({ title: null, eyebrow: null, footnote: null }),
    ]);
    expect(screen.queryByRole("heading", { level: 2 })).toBeNull();
    expect(screen.getAllByRole("term")).toHaveLength(4);
  });

  it("highlight shows the case study cover next to the text", () => {
    const block = highlight();
    renderBlocks([
      hero({ portrait: null }),
      highlight({
        caseStudy: {
          ...block.caseStudy,
          cover: {
            url: "/media/fedcba9876543210fedcba9876543210.webp",
            alt: "Écran de la plateforme",
          },
        },
      }),
    ]);
    expect(
      screen.getByRole("img", { name: "Écran de la plateforme" }),
    ).toHaveAttribute("src", "/media/fedcba9876543210fedcba9876543210.webp");
  });

  it("highlight without cover renders no image", () => {
    renderBlocks([hero({ portrait: null }), highlight()]);
    expect(screen.queryByRole("img")).toBeNull();
  });

  it("checklist numbers its items without check marks", () => {
    const { container } = renderBlocks([hero(), checklist()]);
    const section = screen.getByRole("region", { name: "Ce que vous obtenez" });
    const list = within(section).getByRole("list");
    expect(within(list).getAllByRole("listitem")).toHaveLength(2);
    expect(list).toHaveTextContent("01");
    expect(list).toHaveTextContent("02");
    expect(container.textContent).not.toContain("✓");
    expect(within(section).getByText("Sans engagement.")).toBeInTheDocument();
  });

  it("never renders a portrait outside the site media", () => {
    renderBlocks([
      hero({ portrait: { url: "https://evil.test/x.png", alt: "Portrait" } }),
    ]);
    expect(screen.queryByRole("img")).toBeNull();
  });

  it("highlight omits nothing when complete and shows Chiffres au with the oldest date", () => {
    renderBlocks([hero(), highlight()]);
    const section = within(
      screen.getByRole("region", {
        name: "archilan.fr : seul, avec des agents",
      }),
    );
    expect(section.getByText("03 · La preuve")).toBeInTheDocument();
    expect(section.getByText("ArchiLAN")).toBeInTheDocument();

    const terms = section.getAllByRole("term").map((t) => t.textContent);
    const values = section.getAllByRole("definition").map((d) => d.textContent);
    expect(terms).toEqual([
      "pull requests fusionnées",
      "de couverture",
      "PR par mois",
    ]);
    expect(values).toEqual([`1${NNBSP}142`, `86,8${NNBSP}%`, `≈${NNBSP}170`]);

    const panel = section.getByRole("figure", {
      name: "Ce qui bloque chaque pull request",
    });
    const list = within(panel).getByRole("list");
    expect(list).toHaveAttribute("role", "list");
    expect(within(list).getAllByRole("listitem")).toHaveLength(2);
    expect(
      within(panel).getByText("Une release à chaque fusion."),
    ).toBeInTheDocument();

    expect(
      section.getByText(
        "Aucune fusion dans main n'a pu contourner les contrôles.",
      ),
    ).toBeInTheDocument();
    expect(
      section.getByText("Chiffres au 22 novembre 2026."),
    ).toBeInTheDocument();
    expect(
      section.getByRole("link", { name: "Lire l'étude de cas" }),
    ).toHaveAttribute("href", "/realisations/plateforme-archilan");
    const external = section.getByRole("link", {
      name: "Les dépôts d'ArchiLAN",
    });
    expect(external).toHaveAttribute("href", "https://github.com/ArchiLAN-dev");
    expect(external).toHaveAttribute("rel", "noopener noreferrer");
    expect(external).not.toHaveAttribute("target");
  });

  it("highlight falls back to the case study title and summary", () => {
    renderBlocks([
      hero(),
      highlight({ title: null, intro: null, checklist: null, quote: null }),
    ]);
    expect(
      screen.getByRole("heading", { level: 2, name: "Plateforme ArchiLAN" }),
    ).toBeInTheDocument();
    expect(screen.getByText("Le résumé de l'étude.")).toBeInTheDocument();
    expect(screen.queryByRole("figure")).toBeNull();
    expect(screen.queryByRole("blockquote")).toBeNull();
  });

  it("highlight without figures shows no figures and no date line", () => {
    const block = highlight();
    renderBlocks([
      hero(),
      highlight({ caseStudy: { ...block.caseStudy, figures: [], asOf: null } }),
    ]);
    expect(screen.queryByRole("term")).toBeNull();
    expect(screen.queryByText(/Chiffres au/)).toBeNull();
    expect(
      screen.getByRole("link", { name: "Lire l'étude de cas" }),
    ).toBeInTheDocument();
  });

  it("cta shows availability as text, not a badge", () => {
    const { container } = renderBlocks([hero(), cta()], {
      label: "Disponible à partir du 5 janvier 2027",
      status: "available_from",
    });
    const band = screen.getByRole("region", {
      name: "Commencez par un audit court",
    });
    const line = within(band).getByText(
      "Disponible à partir du 5 janvier 2027",
    );
    expect(line.tagName).toBe("P");
    expect(line.children).toHaveLength(0);
    expect(container.querySelector("[data-status]")).toBeNull();
    expect(
      within(band).getByRole("link", { name: "Demander un audit" }),
    ).toHaveAttribute("href", "mailto:a@b.fr");
    expect(
      within(band).getByRole("link", { name: "ou m'écrire directement" }),
    ).toHaveAttribute("href", "/a-propos");
  });

  // Meme code couleur que le badge de /contact : le libelle seul ne dit pas
  // le statut (« Disponible à partir du… » n'est pas une disponibilite).
  it("availability dot follows the status, not the wording", () => {
    const cases = [
      [AVAILABLE, /dotOk/],
      [
        { label: "Disponible à partir du 3 mars", status: "available_from" },
        /dotWarn/,
      ],
      [{ label: "En mission", status: "on_mission" }, /dotMuted/],
    ] as const;
    for (const [availability, dot] of cases) {
      renderBlocks([hero(), cta()], availability);
      const lines = screen.getAllByText(availability.label);
      expect(lines).toHaveLength(2);
      for (const line of lines) {
        expect(line.className).toMatch(dot);
      }
      cleanup();
    }
  });

  it("cta hides availability when not asked or unknown", () => {
    renderBlocks(
      [hero({ portrait: null }), cta({ showAvailability: false })],
      AVAILABLE,
    );
    expect(screen.queryByText("Disponible")).toBeNull();
    cleanup();
    renderBlocks([hero(), cta()], null);
    expect(
      screen.getByRole("region", { name: "Commencez par un audit court" }),
    ).not.toHaveTextContent("Disponible");
  });

  it("reviews link each source to the original review", () => {
    renderBlocks([hero(), reviews()]);
    const figures = screen.getAllByRole("figure");
    expect(figures).toHaveLength(2);
    const first = within(figures[0]!);
    expect(first.getByRole("blockquote")).toHaveTextContent(
      "Un travail remarquable.",
    );
    const caption = figures[0]!.querySelector("figcaption");
    expect(caption).toHaveTextContent("Claire Martin, CTO · Malt");
    const source = first.getByRole("link", { name: "Malt" });
    expect(source).toHaveAttribute(
      "href",
      "https://www.malt.fr/profile/exemple",
    );
    expect(source).toHaveAttribute("rel", "noopener noreferrer");
    expect(source).not.toHaveAttribute("target");
    expect(first.getByText("Note : 5/5")).toBeInTheDocument();

    const second = figures[1]!;
    expect(second.querySelector("figcaption")).toHaveTextContent(
      "Paul Durand · LinkedIn",
    );
    expect(within(second).queryByText(/Note/)).toBeNull();
    expect(
      document.querySelector('script[type="application/ld+json"]'),
    ).toBeNull();
  });

  it("references link to the case study only when it is visible", () => {
    renderBlocks([hero(), references()]);
    const links = screen.getAllByRole("link", { name: /Lire l'étude de cas/ });
    expect(links).toHaveLength(1);
    expect(links[0]).toHaveAttribute("href", "/realisations/plateforme-media");
    expect(
      screen.getByText("Et plus de 150 développeurs formés."),
    ).toBeInTheDocument();
  });

  it("numbers the steps in an ordered list", () => {
    renderBlocks([hero(), steps()]);
    const list = screen.getByRole("list");
    expect(list.tagName).toBe("OL");
    expect(within(list).getAllByRole("listitem")).toHaveLength(3);
    expect(list).toHaveTextContent("01");
  });

  it("shows step labels in an unordered list when not numbered", () => {
    renderBlocks([
      hero(),
      steps({
        numbered: false,
        items: [
          { label: "01 · Le problème", title: "Trop de code", text: "." },
        ],
      }),
    ]);
    const list = screen.getByRole("list");
    expect(list.tagName).toBe("UL");
    expect(within(list).getByText("01 · Le problème")).toBeInTheDocument();
  });

  it("unknown block type is skipped", () => {
    const unknown = {
      id: "00000000-0000-4000-8000-0000000000ff",
      type: "carousel",
      title: "Carrousel",
    } as unknown as PublicBlock;
    renderBlocks([hero(), unknown, checklist()]);
    expect(screen.queryByText("Carrousel")).toBeNull();
    expect(
      screen.getByRole("heading", { level: 2, name: "Ce que vous obtenez" }),
    ).toBeInTheDocument();
  });

  it("javascript href stored in db is neutralised at render", () => {
    const { container } = renderBlocks([
      hero({
        primaryCta: { label: "Piège", href: "javascript:alert(1)" },
        secondaryCta: null,
      }),
      highlight({
        links: [{ label: "Autre piège", href: "JaVa\tscript:x()" }],
      }),
      cta({ button: { label: "Piège 3", href: " javascript:alert(1)" } }),
    ]);
    for (const name of ["Piège", "Autre piège", "Piège 3"]) {
      const element = screen.getByText(name, { selector: "a" });
      expect(element).not.toHaveAttribute("href");
    }
    expect(container.innerHTML).not.toMatch(/javascript/i);
  });

  it("keeps mailto and site paths plain, without rel", () => {
    renderBlocks([hero()]);
    const mail = screen.getByRole("link", { name: "Parlons de votre équipe" });
    expect(mail).not.toHaveAttribute("rel");
    expect(mail).not.toHaveAttribute("target");
  });
});
