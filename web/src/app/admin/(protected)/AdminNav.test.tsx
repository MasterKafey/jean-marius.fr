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
  it("shows Réglages to Jean only", () => {
    vi.mocked(usePathname).mockReturnValue("/admin/disponibilite");
    render(<AdminNav role="owner" />);
    expect(names()).toEqual([
      "Disponibilité",
      "Articles",
      "Catégories",
      "Réglages",
    ]);
    cleanup();
    render(<AdminNav role="agent" />);
    expect(names()).toEqual(["Disponibilité", "Articles", "Catégories"]);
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
