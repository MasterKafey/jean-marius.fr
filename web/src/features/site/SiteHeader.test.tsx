// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { usePathname } from "next/navigation";
import { afterEach, describe, expect, it, vi } from "vitest";
import { SiteHeader } from "./SiteHeader";

vi.mock("next/navigation", () => ({ usePathname: vi.fn() }));
vi.mock("@/features/availability/AvailabilityBadge", () => ({
  AvailabilityBadge: ({ compact }: { compact?: boolean }) => (
    <p data-testid="badge" data-compact={String(Boolean(compact))}>
      Disponible
    </p>
  ),
}));

afterEach(cleanup);

describe("SiteHeader", () => {
  it("links the logo home, current on the home page only", () => {
    vi.mocked(usePathname).mockReturnValue("/");
    render(<SiteHeader />);
    expect(screen.getByRole("link", { name: "Jean Marius" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    cleanup();
    vi.mocked(usePathname).mockReturnValue("/articles");
    render(<SiteHeader />);
    const logo = screen.getByRole("link", { name: "Jean Marius" });
    expect(logo).toHaveAttribute("href", "/");
    expect(logo).not.toHaveAttribute("aria-current");
  });

  it("renders the compact badge, the full nav and the mobile entry points", () => {
    vi.mocked(usePathname).mockReturnValue("/articles/un-article");
    const { container } = render(<SiteHeader />);
    expect(container.querySelector("header")).toHaveClass("site-header");
    expect(screen.getByTestId("badge")).toHaveAttribute("data-compact", "true");

    const full = screen.getByRole("navigation", {
      name: "Navigation principale",
    });
    expect(
      within(full)
        .getAllByRole("link")
        .map((l) => l.textContent),
    ).toEqual(["Offre", "Réalisations", "Articles", "À propos", "Contact"]);
    expect(
      within(full).getByRole("link", { name: "Articles" }),
    ).toHaveAttribute("aria-current", "page");

    // Hors de la nav complete : le « Contact » mis en avant et le menu mobile.
    const contacts = screen.getAllByRole("link", { name: "Contact" });
    expect(contacts).toHaveLength(2);
    for (const contact of contacts) {
      expect(contact).toHaveAttribute("href", "/contact");
      expect(contact).not.toHaveAttribute("aria-current");
    }
    expect(screen.getByRole("button", { name: "Menu" })).toBeInTheDocument();
  });

  it("leads Contact to the contact page, current there", () => {
    vi.mocked(usePathname).mockReturnValue("/contact");
    render(<SiteHeader />);
    for (const contact of screen.getAllByRole("link", { name: "Contact" })) {
      expect(contact).toHaveAttribute("href", "/contact");
      expect(contact).toHaveAttribute("aria-current", "page");
    }
  });
});
