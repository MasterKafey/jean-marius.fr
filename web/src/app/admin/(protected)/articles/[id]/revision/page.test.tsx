// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminArticle,
  listAdminCategories,
} from "@/features/articles/adminReads";
import { renderPreview } from "@/features/articles/actions";
import RevisionPage from "./page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/articles/adminReads", () => ({
  getAdminArticle: vi.fn(),
  listAdminCategories: vi.fn(),
}));
vi.mock("@/features/articles/actions", () => ({
  renderPreview: vi.fn(async (source: string) => (
    <p data-testid="preview">{`rendu: ${source}`}</p>
  )),
}));
vi.mock("@/features/articles/RevisionDecision", () => ({
  RevisionDecision: (props: { id: string; version: number }) => (
    <form aria-label="décision">
      <button type="submit">Valider la révision</button>
      <button type="submit">Rejeter la révision</button>
      {`v${props.version}`}
    </form>
  ),
}));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";
const MISSIONS = "0190a0b4-2f1e-7c3a-9b1d-000000000001";
const ARCHI = "0190a0b4-2f1e-7c3a-9b1d-000000000002";

function content(title: string, categoryId = MISSIONS) {
  return {
    title,
    seoTitle: null,
    slug: "s",
    description: "",
    body: "Corps proposé",
    categoryId,
    coverMediaId: null,
    coverAlt: null,
    coverUrl: null,
  };
}

function view(overrides: Record<string, unknown> = {}) {
  return {
    id: ID,
    status: "published",
    scheduled: false,
    version: 9,
    content: content("En ligne"),
    pendingRevision: {
      content: content("Proposé", ARCHI),
      authorRole: "agent",
      createdAt: "2026-12-10T09:30:00+01:00",
      changedFields: ["categoryId", "title"],
    },
    publishedAt: "2026-12-01T09:00:00+01:00",
    formerSlugs: [],
    createdAt: "2026-12-01T09:00:00+01:00",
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

async function renderPage(id = ID) {
  return render(await RevisionPage({ params: Promise.resolve({ id }) }));
}

beforeEach(() => {
  session("owner");
  vi.mocked(getAdminArticle).mockResolvedValue(view() as never);
  vi.mocked(listAdminCategories).mockResolvedValue([
    { id: MISSIONS, name: "Missions", slug: "missions", articleCount: 1 },
    { id: ARCHI, name: "Architecture", slug: "architecture", articleCount: 0 },
  ]);
});
afterEach(cleanup);

describe("RevisionPage", () => {
  it("shows the author, the Paris date and time, then the diff with names", async () => {
    await renderPage();

    expect(requireSession).toHaveBeenCalledWith(
      `/admin/articles/${ID}/revision`,
    );
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Révision en attente",
    );
    expect(screen.getByText(/Proposée par l'agent/)).toHaveTextContent(
      "Proposée par l'agent le 10 décembre 2026 à 09:30",
    );
    expect(screen.getByRole("heading", { name: "Titre" })).toBeInTheDocument();
    expect(
      screen.getByText("Architecture", { selector: "ins *, ins" }),
    ).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "En ligne" })).toHaveAttribute(
      "href",
      `/admin/articles/${ID}`,
    );
  });

  it("warns when the live article changed after the revision", async () => {
    await renderPage();
    expect(
      screen.queryByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeNull();
    cleanup();

    vi.mocked(getAdminArticle).mockResolvedValue(
      view({ updatedAt: "2026-12-10T10:15:00+01:00" }) as never,
    );
    await renderPage();
    expect(
      screen.getByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeVisible();
    // Le diff compare toujours le contenu en ligne a la revision.
    expect(screen.getByRole("heading", { name: "Titre" })).toBeInTheDocument();
  });

  it("says when Jean proposed it", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue(
      view({
        pendingRevision: { ...view().pendingRevision, authorRole: "owner" },
      }) as never,
    );
    await renderPage();
    expect(screen.getByText(/Proposée par Jean/)).toBeInTheDocument();
  });

  it("offers Jean the decision on the version this page rendered", async () => {
    await renderPage();
    expect(screen.getByRole("form", { name: "décision" })).toHaveTextContent(
      "v9",
    );
    expect(
      screen.queryByText("Seul Jean peut valider ou rejeter cette révision."),
    ).toBeNull();
  });

  it("agent sees revision read-only", async () => {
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
    // Le diff reste visible.
    expect(screen.getByRole("heading", { name: "Titre" })).toBeInTheDocument();
  });

  it("renders the revision body through the server preview, folded", async () => {
    await renderPage();

    expect(renderPreview).toHaveBeenCalledWith("Corps proposé");
    const preview = screen.getByTestId("preview");
    expect(preview).toHaveTextContent("rendu: Corps proposé");
    const details = preview.closest("details");
    expect(details?.querySelector("summary")).toHaveTextContent(
      "Aperçu de la révision",
    );
  });

  it("without a pending revision, says so and links back to the article", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue(
      view({ pendingRevision: null }) as never,
    );
    await renderPage();

    expect(screen.getByText("Aucune révision en attente.")).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Retour à l'article" }),
    ).toHaveAttribute("href", `/admin/articles/${ID}`);
    expect(screen.queryByRole("form", { name: "décision" })).toBeNull();
  });

  it("is a 404 for an unknown article or a malformed id", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue("not_found");
    await expect(renderPage()).rejects.toThrow("NEXT_NOT_FOUND");
    await expect(renderPage("nope")).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalled();
  });

  it("shows an alert with Recharger when the article cannot be read", async () => {
    vi.mocked(listAdminCategories).mockResolvedValue(null);
    await renderPage();

    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire la révision, réessayez.",
    );
    expect(screen.getByRole("link", { name: "Recharger" })).toHaveAttribute(
      "href",
      `/admin/articles/${ID}/revision`,
    );
    expect(screen.queryByRole("form", { name: "décision" })).toBeNull();
  });
});
