// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { requireSession } from "@/features/auth/requireSession";
import { listAdminPages } from "@/features/pages-admin/adminReads";
import PagesPage from "./page";

vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/pages-admin/adminReads", () => ({
  listAdminPages: vi.fn(),
}));

const AT = "2026-12-10T09:30:00+01:00";

beforeEach(() => {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role: "owner",
    email: "x@example.test",
  });
  vi.mocked(listAdminPages).mockResolvedValue([
    {
      key: "accueil",
      label: "Accueil",
      updatedAt: AT,
      hasPendingRevision: false,
    },
    { key: "offre", label: "Offre", updatedAt: AT, hasPendingRevision: true },
    {
      key: "a-propos",
      label: "À propos",
      updatedAt: AT,
      hasPendingRevision: false,
    },
    {
      key: "realisations",
      label: "Réalisations",
      updatedAt: AT,
      hasPendingRevision: false,
    },
    {
      key: "contact",
      label: "Contact",
      updatedAt: AT,
      hasPendingRevision: false,
    },
    {
      key: "mentions-legales",
      label: "Mentions légales",
      updatedAt: AT,
      hasPendingRevision: false,
    },
  ]);
});
afterEach(cleanup);

describe("PagesPage", () => {
  it("lists the six pages, flagging a pending revision", async () => {
    render(await PagesPage());

    expect(requireSession).toHaveBeenCalledWith("/admin/pages");
    const rows = screen.getAllByRole("row").slice(1);
    expect(
      rows.map((row) => within(row).getAllByRole("link")[0]?.textContent),
    ).toEqual([
      "Accueil",
      "Offre",
      "À propos",
      "Réalisations",
      "Contact",
      "Mentions légales",
    ]);
    expect(screen.getByRole("link", { name: "Offre" })).toHaveAttribute(
      "href",
      "/admin/pages/offre",
    );
    expect(
      screen.getByRole("link", { name: "Révision en attente : Offre" }),
    ).toHaveAttribute("href", "/admin/pages/offre/revision");
    expect(screen.getAllByText("Révision en attente")).toHaveLength(1);
  });

  it("shows an alert when the pages cannot be read", async () => {
    vi.mocked(listAdminPages).mockResolvedValue(null);
    render(await PagesPage());
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire les pages, réessayez.",
    );
  });
});
