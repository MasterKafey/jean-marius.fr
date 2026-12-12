// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminPage,
  listCaseStudyOptions,
} from "@/features/pages-admin/adminReads";
import PageRevisionPage from "./page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/pages-admin/adminReads", () => ({
  getAdminPage: vi.fn(),
  listCaseStudyOptions: vi.fn(),
}));
vi.mock("@/features/pages-admin/actions", () => ({
  decidePageRevision: vi.fn(),
}));
vi.mock("@/features/articles/RevisionDecision", () => ({
  RevisionDecision: (props: {
    version: number;
    fields: Record<string, string>;
  }) => (
    <form aria-label="décision">
      <button type="submit">Valider la révision</button>
      <button type="submit">Rejeter la révision</button>
      {`v${props.version} ${props.fields.key}`}
    </form>
  ),
}));

const A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";
const C = "0190a0b4-2f1e-7c3a-9b1d-00000000000c";

function points(id: string, title: string) {
  return { id, type: "checklist", title, items: ["Un"], footnote: null };
}

function view(overrides: Record<string, unknown> = {}) {
  return {
    key: "offre",
    label: "Offre",
    version: 6,
    content: {
      seoTitle: null,
      description: "En ligne",
      blocks: [points(A, "Garder"), points(B, "Changer"), points(C, "Retirer")],
    },
    pendingRevision: {
      content: {
        seoTitle: null,
        description: "Proposée",
        blocks: [points(A, "Garder"), points(B, "Changé")],
      },
      authorRole: "agent",
      createdAt: "2026-12-10T09:30:00+01:00",
      changedFields: ["description"],
    },
    updatedAt: "2026-12-10T09:30:00+01:00",
    ...overrides,
  };
}

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

async function renderPage(key = "offre") {
  return render(await PageRevisionPage({ params: Promise.resolve({ key }) }));
}

beforeEach(() => {
  session("owner");
  vi.mocked(getAdminPage).mockResolvedValue(view() as never);
  vi.mocked(listCaseStudyOptions).mockResolvedValue([]);
});
afterEach(cleanup);

describe("PageRevisionPage", () => {
  it("warns when the live page changed after the revision", async () => {
    await renderPage();
    expect(
      screen.queryByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeNull();
    cleanup();

    vi.mocked(getAdminPage).mockResolvedValue(
      view({ updatedAt: "2026-12-10T11:00:00+01:00" }) as never,
    );
    await renderPage();
    expect(
      screen.getByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeVisible();
  });

  it("shows the author, the SEO changes, then the block changes", async () => {
    await renderPage();

    expect(requireSession).toHaveBeenCalledWith("/admin/pages/offre/revision");
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Révision en attente",
    );
    expect(screen.getByText(/Proposée par l'agent/)).toHaveTextContent(
      "Proposée par l'agent le 10 décembre 2026 à 09:30",
    );
    expect(
      screen.getByRole("heading", { name: "Description" }),
    ).toBeInTheDocument();

    const changed = screen.getByRole("region", {
      name: "Liste de points — Changé",
    });
    expect(within(changed).getByText("Bloc modifié")).toBeInTheDocument();
    expect(
      within(changed).getByText("Changé", { selector: "ins *, ins" }),
    ).toBeInTheDocument();
    const removed = screen.getByRole("region", {
      name: "Liste de points — Retirer",
    });
    expect(within(removed).getByText("Bloc retiré")).toBeInTheDocument();
    // Bloc inchangé : replié.
    const folded = screen.getByText("Blocs inchangés (1)").closest("details");
    expect(folded).not.toHaveAttribute("open");
    expect(folded).toHaveTextContent("1. Liste de points — Garder");
  });

  it("offers Jean the decision on the version this page rendered", async () => {
    await renderPage();
    expect(screen.getByRole("form", { name: "décision" })).toHaveTextContent(
      "v6 offre",
    );
  });

  it("revision page is read-only for agent", async () => {
    session("agent");
    await renderPage();

    expect(screen.queryByRole("form", { name: "décision" })).toBeNull();
    expect(
      screen.queryByRole("button", { name: "Valider la révision" }),
    ).toBeNull();
    expect(
      screen.queryByRole("button", { name: "Rejeter la révision" }),
    ).toBeNull();
    expect(
      screen.getByText("Seul Jean peut valider ou rejeter cette révision."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("heading", { name: "Description" }),
    ).toBeInTheDocument();
  });

  it("without a pending revision, says so and links back to the page", async () => {
    vi.mocked(getAdminPage).mockResolvedValue(
      view({ pendingRevision: null }) as never,
    );
    await renderPage();
    expect(screen.getByText("Aucune révision en attente.")).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Retour à la page" }),
    ).toHaveAttribute("href", "/admin/pages/offre");
  });

  it("is a 404 for an unknown page key", async () => {
    await expect(renderPage("nope")).rejects.toThrow("NEXT_NOT_FOUND");
    vi.mocked(getAdminPage).mockResolvedValue("not_found");
    await expect(renderPage()).rejects.toThrow("NEXT_NOT_FOUND");
  });

  it("shows an alert with Recharger when the page cannot be read", async () => {
    vi.mocked(listCaseStudyOptions).mockResolvedValue(null);
    await renderPage();
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire la révision, réessayez.",
    );
    expect(screen.queryByRole("form", { name: "décision" })).toBeNull();
  });
});
