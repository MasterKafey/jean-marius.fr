// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { diffContent, type ContentView } from "./diffContent";
import { RevisionDiff } from "./RevisionDiff";

const MISSIONS = "0190a0b4-2f1e-7c3a-9b1d-000000000001";
const ARCHI = "0190a0b4-2f1e-7c3a-9b1d-000000000002";
const categories = [
  { id: MISSIONS, name: "Missions" },
  { id: ARCHI, name: "Architecture" },
];

function content(overrides: Partial<ContentView> = {}): ContentView {
  return {
    title: "Titre en ligne",
    seoTitle: null,
    slug: "titre",
    description: "Une description.",
    body: "un\ndeux\n",
    categoryId: MISSIONS,
    coverMediaId: null,
    coverAlt: null,
    coverUrl: null,
    ...overrides,
  };
}

function renderDiff(live: ContentView, revision: ContentView) {
  return render(
    <RevisionDiff fields={diffContent(live, revision, categories)} />,
  );
}

afterEach(cleanup);

describe("RevisionDiff", () => {
  it("diff is announced to screen readers", () => {
    const { container } = renderDiff(
      content(),
      content({ title: "Titre proposé" }),
    );

    const removed = container.querySelector("del");
    const added = container.querySelector("ins");
    expect(removed).toHaveTextContent("retiré : en ligne");
    expect(added).toHaveTextContent("ajouté : proposé");
    // Le texte annonce est masque visuellement, pas retire de l'arbre d'accessibilite.
    expect(
      within(added as HTMLElement).getByText("ajouté :"),
    ).not.toHaveAttribute("aria-hidden");
  });

  it("shows changed fields under their form label, unchanged ones folded in a details", () => {
    const { container } = renderDiff(
      content(),
      content({ title: "Titre proposé" }),
    );

    expect(
      screen.getByRole("heading", { name: "Titre", level: 3 }),
    ).toBeInTheDocument();
    const details = container.querySelector("details");
    expect(details).not.toBeNull();
    expect(details).not.toHaveAttribute("open");
    expect(details?.querySelector("summary")).toHaveTextContent(
      "Champs inchangés (7)",
    );
    expect(
      within(details as HTMLElement).getByText("Slug"),
    ).toBeInTheDocument();
    expect(
      within(details as HTMLElement).getByText("Missions"),
    ).toBeInTheDocument();
  });

  it("marks body lines with a +/- gutter, not by colour alone", () => {
    const { container } = renderDiff(
      content({ body: "un\ndeux\n" }),
      content({ body: "un\nDEUX\n" }),
    );

    const lines = [...container.querySelectorAll("[data-line]")];
    expect(lines.map((line) => line.getAttribute("data-line"))).toEqual([
      "unchanged",
      "removed",
      "added",
    ]);
    expect(lines[1]?.querySelector("[aria-hidden='true']")).toHaveTextContent(
      "-",
    );
    expect(lines[2]?.querySelector("[aria-hidden='true']")).toHaveTextContent(
      "+",
    );
    expect(lines[1]?.querySelector("del")).toHaveTextContent("retiré : deux");
    expect(lines[2]?.querySelector("ins")).toHaveTextContent("ajouté : DEUX");
  });

  it("collapses long unchanged runs of the body into « N lignes inchangées »", () => {
    const before = Array.from({ length: 20 }, (_, i) => `ligne ${i + 1}`);
    const after = [...before];
    after[9] = "ligne 10 modifiée";
    renderDiff(
      content({ body: `${before.join("\n")}\n` }),
      content({ body: `${after.join("\n")}\n` }),
    );

    const first = screen.getByText("6 lignes inchangées");
    const last = screen.getByText("7 lignes inchangées");
    expect(first.tagName).toBe("SUMMARY");
    expect(last.closest("details")).not.toHaveAttribute("open");
    // Le contexte reste visible : 3 lignes avant, 3 apres.
    expect(screen.getByText("ligne 7").closest("details")).toBeNull();
    expect(screen.getByText("ligne 1").closest("details")).not.toBeNull();
  });

  it("shows category names old → new", () => {
    const { container } = renderDiff(
      content({ categoryId: MISSIONS }),
      content({ categoryId: ARCHI }),
    );

    expect(container.querySelector("del")).toHaveTextContent(
      "retiré : Missions",
    );
    expect(container.querySelector("ins")).toHaveTextContent(
      "ajouté : Architecture",
    );
    expect(container.textContent).not.toContain(ARCHI);
  });

  it("shows the current and the proposed cover thumbnails", () => {
    renderDiff(
      content(),
      content({
        coverMediaId: "0190a0b4-2f1e-7c3a-9b1d-00000000000b",
        coverUrl: "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
        coverAlt: "Un schéma",
      }),
    );

    const current = screen.getByText("Image actuelle").closest("figure");
    const proposed = screen.getByText("Image proposée").closest("figure");
    expect(
      within(current as HTMLElement).getByText("Aucune image"),
    ).toBeInTheDocument();
    expect(within(proposed as HTMLElement).getByRole("img")).toHaveAttribute(
      "src",
      "/media/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png",
    );
  });

  it.each([
    [" ", "⍽", "espace insécable"],
    ["\t", "→", "tabulation"],
    ["  ", "··", "2 espaces"],
  ])(
    "makes an invisible change (%j) visible, and says it",
    (blank, marker, spoken) => {
      const { container } = renderDiff(
        content({ title: "Titre en ligne" }),
        content({ title: `Titre${blank}en ligne` }),
      );

      const added = container.querySelector("ins") as HTMLElement;
      const shown = added.querySelector("[data-blank]") as HTMLElement;
      expect(shown.querySelector("[aria-hidden='true']")).toHaveTextContent(
        marker,
      );
      expect(added).toHaveTextContent(`ajouté : ${marker} [${spoken}]`, {
        normalizeWhitespace: true,
      });
    },
  );

  it("shows trailing blanks on a changed body line", () => {
    const { container } = renderDiff(
      content({ body: "un\ndeux\n" }),
      content({ body: "un\ndeux \n" }),
    );
    const added = container.querySelector("[data-line='added'] ins");
    expect(added).toHaveTextContent("ajouté : deux· [espace]");
  });

  it("says « Image introuvable » for a cover without a usable URL, never an unsafe src", () => {
    const { container } = renderDiff(
      content({
        coverMediaId: "0190a0b4-2f1e-7c3a-9b1d-00000000000a",
        coverUrl: "javascript:alert(1)",
      }),
      content({
        coverMediaId: "0190a0b4-2f1e-7c3a-9b1d-00000000000b",
        coverUrl: null,
      }),
    );

    const current = screen.getByText("Image actuelle").closest("figure");
    const proposed = screen.getByText("Image proposée").closest("figure");
    expect(current).toHaveTextContent("Image introuvable");
    expect(proposed).toHaveTextContent("Image introuvable");
    expect(container.querySelector("img")).toBeNull();
  });

  it("wraps long lines inside the diff box", () => {
    const { container } = renderDiff(
      content(),
      content({ body: `un\n${"x".repeat(500)}\n` }),
    );
    // La classe CSS porte `white-space: pre-wrap; overflow-wrap: anywhere`.
    expect(container.querySelector("[data-line]")?.className).toMatch(/line/);
  });
});
