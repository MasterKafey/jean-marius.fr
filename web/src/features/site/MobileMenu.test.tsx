// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { usePathname } from "next/navigation";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { MobileMenu } from "./MobileMenu";

vi.mock("next/navigation", () => ({ usePathname: vi.fn() }));

beforeEach(() => {
  vi.mocked(usePathname).mockReturnValue("/articles/un-article");
});
afterEach(cleanup);

function menuButton(): HTMLElement {
  return screen.getByRole("button", { name: /Menu|Fermer/ });
}

describe("MobileMenu", () => {
  it("mobile menu toggles aria-expanded and exposes four links", () => {
    render(<MobileMenu />);
    const button = menuButton();
    expect(button).toHaveTextContent("Menu");
    expect(button).toHaveAttribute("aria-expanded", "false");
    expect(button).toHaveAttribute("aria-controls", "menu-mobile");
    expect(
      screen.queryByRole("navigation", { name: "Navigation principale" }),
    ).toBeNull();

    fireEvent.click(button);

    expect(button).toHaveTextContent("Fermer");
    expect(button).toHaveAttribute("aria-expanded", "true");
    const nav = screen.getByRole("navigation", {
      name: "Navigation principale",
    });
    expect(nav).toHaveAttribute("id", "menu-mobile");
    const links = Array.from(nav.querySelectorAll("a"));
    expect(links.map((l) => l.textContent)).toEqual([
      "Offre",
      "Réalisations",
      "Articles",
      "À propos",
    ]);
    expect(links.map((l) => l.getAttribute("href"))).toEqual([
      "/offre",
      "/realisations",
      "/articles",
      "/a-propos",
    ]);

    fireEvent.click(button);
    expect(button).toHaveAttribute("aria-expanded", "false");
  });

  it("marks the current section, sub-pages included", () => {
    render(<MobileMenu />);
    fireEvent.click(menuButton());
    expect(screen.getByRole("link", { name: "Articles" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    expect(screen.getByRole("link", { name: "Offre" })).not.toHaveAttribute(
      "aria-current",
    );
  });

  it("closes on Escape and gives focus back to the button", () => {
    render(<MobileMenu />);
    const button = menuButton();
    fireEvent.click(button);
    screen.getByRole("link", { name: "Offre" }).focus();

    fireEvent.keyDown(document, { key: "Escape" });

    expect(button).toHaveAttribute("aria-expanded", "false");
    expect(button).toHaveFocus();
  });

  it("closes when a link is followed", () => {
    render(<MobileMenu />);
    const button = menuButton();
    fireEvent.click(button);
    // jsdom ne sait pas changer de document : on bloque la navigation.
    const block = (event: Event) => event.preventDefault();
    document.addEventListener("click", block);
    try {
      fireEvent.click(screen.getByRole("link", { name: "Réalisations" }));
    } finally {
      document.removeEventListener("click", block);
    }
    expect(button).toHaveAttribute("aria-expanded", "false");
  });

  it("closes after any navigation, not only through its own links", () => {
    const { rerender } = render(<MobileMenu />);
    fireEvent.click(menuButton());
    expect(menuButton()).toHaveAttribute("aria-expanded", "true");

    // Le logo, un appel a l'action de la page ou le bouton Retour changent l'adresse.
    vi.mocked(usePathname).mockReturnValue("/offre");
    rerender(<MobileMenu />);

    expect(menuButton()).toHaveAttribute("aria-expanded", "false");
    expect(
      screen.queryByRole("navigation", { name: "Navigation principale" }),
    ).toBeNull();
  });
});
