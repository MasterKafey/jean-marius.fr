// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { usePathname } from "next/navigation";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { SiteFooter } from "./SiteFooter";

vi.mock("next/navigation", () => ({ usePathname: vi.fn() }));

beforeEach(() => {
  vi.mocked(usePathname).mockReturnValue("/offre");
});
afterEach(cleanup);

describe("SiteFooter", () => {
  it("footer nav lists every page and Contact", () => {
    render(<SiteFooter />);
    const nav = screen.getByRole("navigation", { name: "Pied de page" });
    const links = within(nav).getAllByRole("link");
    expect(links.map((l) => [l.textContent, l.getAttribute("href")])).toEqual([
      ["Offre", "/offre"],
      ["Réalisations", "/realisations"],
      ["Articles", "/articles"],
      ["À propos", "/a-propos"],
      ["Contact", "/contact"],
    ]);
    expect(within(nav).getByRole("link", { name: "Offre" })).toHaveAttribute(
      "aria-current",
      "page",
    );
  });

  it("states the agent mention and links the source code and Malt", () => {
    render(<SiteFooter />);
    expect(
      screen.getByText(
        "Ce site aussi est maintenu avec des agents IA, sous les mêmes contrôles.",
      ),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Code source du site" }),
    ).toHaveAttribute("href", "https://github.com/MasterKafey/jean-marius.fr");
    expect(screen.getByRole("link", { name: "Malt" })).toHaveAttribute(
      "href",
      "https://www.malt.fr/profile/jeanmarius",
    );
    expect(screen.getByRole("link", { name: "LinkedIn" })).toHaveAttribute(
      "href",
      "https://www.linkedin.com/in/jean-marius",
    );
  });

  it("links the legal notice, current on its page", () => {
    vi.mocked(usePathname).mockReturnValue("/mentions-legales");
    render(<SiteFooter />);
    const legal = screen.getByRole("link", { name: "Mentions légales" });
    expect(legal).toHaveAttribute("href", "/mentions-legales");
    expect(legal).toHaveAttribute("aria-current", "page");
  });
});
