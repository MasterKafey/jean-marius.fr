// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { usePathname } from "next/navigation";
import { AdminNav } from "./AdminNav";

vi.mock("next/navigation", () => ({ usePathname: vi.fn() }));

afterEach(cleanup);

function names(): string[] {
  return screen.getAllByRole("link").map((l) => l.textContent ?? "");
}

describe("AdminNav", () => {
  it("hides Messages from the agent", () => {
    vi.mocked(usePathname).mockReturnValue("/admin/avis");
    render(<AdminNav role="agent" unread={4} />);
    expect(names()).not.toContain("Messages");
    expect(screen.queryByText(/non lus?/)).toBeNull();
  });

  it("shows the unread badge to the owner and hides it at 0", () => {
    vi.mocked(usePathname).mockReturnValue("/admin/avis");
    render(<AdminNav role="owner" unread={3} />);
    expect(
      screen.getByRole("link", { name: /Messages.*3 messages non lus/ }),
    ).toHaveAttribute("href", "/admin/messages");
    cleanup();
    render(<AdminNav role="owner" unread={1} />);
    expect(screen.getByText("1 message non lu")).toBeInTheDocument();
    cleanup();
    render(<AdminNav role="owner" unread={0} />);
    expect(screen.queryByText(/non lus?/)).toBeNull();
    cleanup();
    render(<AdminNav role="owner" unread={null} />);
    expect(screen.queryByText(/non lus?/)).toBeNull();
    expect(screen.getByRole("link", { name: "Messages" })).toBeInTheDocument();
  });

  it("shows Réglages to Jean only", () => {
    vi.mocked(usePathname).mockReturnValue("/admin/disponibilite");
    render(<AdminNav role="owner" />);
    expect(names()).toEqual([
      "Disponibilité",
      "Pages",
      "Réalisations",
      "Avis",
      "Messages",
      "Articles",
      "Catégories",
      "Réglages",
    ]);
    cleanup();
    render(<AdminNav role="agent" />);
    expect(names()).toEqual([
      "Disponibilité",
      "Pages",
      "Réalisations",
      "Avis",
      "Articles",
      "Catégories",
    ]);
  });

  it("links Pages, Réalisations and Avis to their sections", () => {
    vi.mocked(usePathname).mockReturnValue("/admin/pages/offre");
    render(<AdminNav role="agent" />);
    expect(screen.getByRole("link", { name: "Pages" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    expect(screen.getByRole("link", { name: "Réalisations" })).toHaveAttribute(
      "href",
      "/admin/realisations",
    );
    expect(screen.getByRole("link", { name: "Avis" })).toHaveAttribute(
      "href",
      "/admin/avis",
    );
  });

  it("marks the current section, sub-pages included", () => {
    vi.mocked(usePathname).mockReturnValue(
      "/admin/articles/0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d",
    );
    render(<AdminNav role="owner" />);
    expect(screen.getByRole("link", { name: "Articles" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    expect(
      screen.getByRole("link", { name: "Disponibilité" }),
    ).not.toHaveAttribute("aria-current");
    expect(
      screen.getByRole("navigation", { name: "Administration" }),
    ).toBeInTheDocument();
  });
});
