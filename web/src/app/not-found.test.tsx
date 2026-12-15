// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import SiteNotFound, {
  metadata as siteNotFoundMetadata,
} from "./(site)/not-found";
import NotFound, { metadata as notFoundMetadata } from "./not-found";

vi.mock("next/navigation", () => ({ usePathname: vi.fn(() => "/inconnue") }));
vi.mock("@/features/availability/AvailabilityBadge", () => ({
  AvailabilityBadge: () => <p data-testid="badge">Disponible</p>,
}));

afterEach(cleanup);

describe("not-found pages", () => {
  it("an unknown address keeps the site header, footer and #contenu", () => {
    const { container } = render(<NotFound />);

    expect(container.querySelector(".site-header")).not.toBeNull();
    expect(container.querySelector("footer")).not.toBeNull();
    expect(container.querySelector("main#contenu")).not.toBeNull();
    expect(
      screen.getByRole("heading", { level: 1, name: "Page introuvable" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Revenir à l'accueil" }),
    ).toHaveAttribute("href", "/");
  });

  it("leaves the name to the root title template", () => {
    // Le modele « %s — Jean Marius » du gabarit racine ajoute le nom.
    expect(notFoundMetadata.title).toBe("Page introuvable");
    expect(siteNotFoundMetadata.title).toBe("Page introuvable");
  });

  it("notFound() inside the site renders the content only, the site layout wraps it", () => {
    const { container } = render(<SiteNotFound />);

    expect(container.querySelector(".site-header")).toBeNull();
    expect(container.querySelector("main#contenu h1")).toHaveTextContent(
      "Page introuvable",
    );
  });
});
