// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminArticle,
  getAgentCanPublish,
  listAdminArticles,
  listAdminCategories,
} from "@/features/articles/adminReads";
import ArticlesPage from "./page";
import EditArticlePage from "./[id]/page";
import NewArticlePage from "./nouveau/page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/articles/adminReads", () => ({
  listAdminArticles: vi.fn(),
  getAdminArticle: vi.fn(),
  listAdminCategories: vi.fn(),
  getAgentCanPublish: vi.fn(),
}));
vi.mock("@/features/articles/ArticleForm", () => ({
  ArticleForm: (props: {
    role: string;
    article: { version: number } | null;
    initial: { title: string };
    initialMessage?: string;
  }) => (
    <form aria-label="article">
      {`${props.role} v${props.article?.version ?? "-"} ${props.initial.title} ${props.initialMessage ?? ""}`}
    </form>
  ),
}));
vi.mock("@/features/articles/PublicationActions", () => ({
  PublicationActions: (props: {
    agentCanPublish: boolean;
    publishedAt: string;
  }) => (
    <form aria-label="actions">
      {`canPublish=${props.agentCanPublish} at=${props.publishedAt}`}
    </form>
  ),
}));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";

const summary = {
  id: ID,
  status: "published",
  scheduled: true,
  title: "Un article programmé",
  slug: "un-article",
  publishedAt: "2027-01-05T09:00:00+01:00",
  updatedAt: "2026-12-10T09:00:00+01:00",
  hasPendingRevision: true,
} as const;

function content(title: string) {
  return {
    title,
    seoTitle: null,
    slug: "s",
    description: "",
    body: "",
    categoryId: null,
    coverMediaId: null,
    coverAlt: null,
    coverUrl: null,
  };
}

const view = {
  id: ID,
  status: "published",
  scheduled: false,
  version: 9,
  content: content("En ligne"),
  pendingRevision: {
    content: content("Révision"),
    authorRole: "agent",
    createdAt: "2026-12-10T09:00:00+01:00",
    changedFields: ["title"],
  },
  publishedAt: "2027-07-14T09:00:00+02:00",
  formerSlugs: [],
  createdAt: "2026-12-10T09:00:00+01:00",
  updatedAt: "2026-12-10T09:00:00+01:00",
} as const;

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

beforeEach(() => {
  session("owner");
  vi.mocked(listAdminArticles).mockResolvedValue([summary]);
  vi.mocked(getAdminArticle).mockResolvedValue(view as never);
  vi.mocked(listAdminCategories).mockResolvedValue([]);
  vi.mocked(getAgentCanPublish).mockResolvedValue(true);
});
afterEach(cleanup);

describe("ArticlesPage", () => {
  it("lists articles with their status, the pending revision badge and a link to edit", async () => {
    render(await ArticlesPage({ searchParams: Promise.resolve({}) }));

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Articles",
    );
    expect(
      screen.getByRole("link", { name: "Un article programmé" }),
    ).toHaveAttribute("href", `/admin/articles/${ID}`);
    expect(screen.getByText("Programmé")).toBeInTheDocument();
    expect(screen.getByText("Révision en attente")).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Nouvel article" }),
    ).toHaveAttribute("href", "/admin/articles/nouveau");
    expect(requireSession).toHaveBeenCalledWith("/admin/articles");
  });

  it("filters by status with exact labels and marks the current filter", async () => {
    render(
      await ArticlesPage({
        searchParams: Promise.resolve({ status: "draft" }),
      }),
    );

    expect(listAdminArticles).toHaveBeenCalledWith("tok", "draft");
    expect(requireSession).toHaveBeenCalledWith("/admin/articles?status=draft");
    const filters = screen.getByRole("navigation", {
      name: "Filtrer par statut",
    });
    const links = within(filters).getAllByRole("link");
    expect(links.map((l) => [l.textContent, l.getAttribute("href")])).toEqual([
      ["Tous", "/admin/articles"],
      ["Brouillon", "/admin/articles?status=draft"],
      ["En relecture", "/admin/articles?status=in_review"],
      ["Publié", "/admin/articles?status=published"],
      ["Dépublié", "/admin/articles?status=unpublished"],
    ]);
    expect(
      within(filters).getByRole("link", { name: "Brouillon" }),
    ).toHaveAttribute("aria-current", "page");
  });

  it("ignores an unknown status", async () => {
    render(
      await ArticlesPage({ searchParams: Promise.resolve({ status: "x" }) }),
    );
    expect(listAdminArticles).toHaveBeenCalledWith("tok", undefined);
  });

  it("says when there is no article", async () => {
    vi.mocked(listAdminArticles).mockResolvedValue([]);
    render(await ArticlesPage({ searchParams: Promise.resolve({}) }));
    expect(screen.getByText("Aucun article.")).toBeInTheDocument();
  });

  it("shows an alert with a reload link when the API fails", async () => {
    vi.mocked(listAdminArticles).mockResolvedValue(null);
    render(await ArticlesPage({ searchParams: Promise.resolve({}) }));
    const alert = screen.getByRole("alert");
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", "/admin/articles");
  });

  it("links the « Révision en attente » badge to the revision, named per article", async () => {
    render(await ArticlesPage({ searchParams: Promise.resolve({}) }));
    expect(
      screen.getByRole("link", {
        name: "Révision en attente : Un article programmé",
      }),
    ).toHaveAttribute("href", `/admin/articles/${ID}/revision`);
  });

  it("confirms a deletion", async () => {
    render(
      await ArticlesPage({ searchParams: Promise.resolve({ supprime: "1" }) }),
    );
    expect(screen.getByRole("status")).toHaveTextContent("Article supprimé.");
  });
});

describe("NewArticlePage", () => {
  it("requires a session and renders an empty form", async () => {
    render(await NewArticlePage());
    expect(requireSession).toHaveBeenCalledWith("/admin/articles/nouveau");
    expect(screen.getByLabelText("article")).toHaveTextContent("owner v-");
    expect(screen.queryByLabelText("actions")).toBeNull();
  });
});

describe("EditArticlePage", () => {
  function params(search: Record<string, string> = {}) {
    return {
      params: Promise.resolve({ id: ID }),
      searchParams: Promise.resolve(search),
    };
  }

  it("renders the live content for Jean, with the version and the Paris date", async () => {
    render(await EditArticlePage(params({ cree: "1" })));

    expect(requireSession).toHaveBeenCalledWith(`/admin/articles/${ID}`);
    expect(screen.getByLabelText("article")).toHaveTextContent(
      "owner v9 En ligne Article enregistré.",
    );
    expect(screen.getByLabelText("actions")).toHaveTextContent(
      "canPublish=true at=2027-07-14T09:00",
    );
    expect(screen.getByText("Révision en attente")).toBeInTheDocument();
  });

  it("shows a banner linking to the pending revision", async () => {
    render(await EditArticlePage(params()));
    const banner = screen
      .getByText("Une révision est en attente")
      .closest("div") as HTMLElement;
    expect(
      within(banner).getByRole("link", { name: "Voir la révision" }),
    ).toHaveAttribute("href", `/admin/articles/${ID}/revision`);
  });

  it("shows no banner without a pending revision", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue({
      ...view,
      pendingRevision: null,
    } as never);
    render(await EditArticlePage(params()));
    expect(screen.queryByText("Une révision est en attente")).toBeNull();
    expect(screen.queryByRole("link", { name: "Voir la révision" })).toBeNull();
  });

  it.each([
    ["validee", "Révision validée."],
    ["rejetee", "Révision rejetée."],
  ])("approve shows Révision validée. (revision=%s)", async (flag, message) => {
    render(await EditArticlePage(params({ revision: flag })));
    expect(screen.getByLabelText("article")).toHaveTextContent(message);
  });

  it("flash not re-shown on reload: the page removes its flag from the URL", async () => {
    window.history.replaceState(
      null,
      "",
      `/admin/articles/${ID}?revision=validee`,
    );
    try {
      render(await EditArticlePage(params({ revision: "validee" })));
      expect(screen.getByLabelText("article")).toHaveTextContent(
        "Révision validée.",
      );
      expect(window.location.search).toBe("");
      cleanup();

      // Rechargement : l'URL n'a plus le drapeau, donc plus de message.
      render(await EditArticlePage(params()));
      expect(screen.getByLabelText("article")).not.toHaveTextContent(
        "Révision validée.",
      );
    } finally {
      window.history.replaceState(null, "", "/");
    }
  });

  it("shows no flash for an unknown flag or on a plain reload", async () => {
    render(await EditArticlePage(params({ revision: "x" })));
    expect(screen.getByLabelText("article")).toHaveTextContent(
      /^owner v9 En ligne\s*$/,
    );
  });

  it("gives the agent the pending revision to edit (its edits land there)", async () => {
    session("agent");
    render(await EditArticlePage(params()));
    expect(screen.getByLabelText("article")).toHaveTextContent(
      "agent v9 Révision",
    );
  });

  it("answers 404 for an unknown or malformed id", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue("not_found");
    await expect(EditArticlePage(params())).rejects.toThrow("NEXT_NOT_FOUND");

    await expect(
      EditArticlePage({
        params: Promise.resolve({ id: "nope" }),
        searchParams: Promise.resolve({}),
      }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalledTimes(2);
  });

  it("shows an alert instead of a stale form when the API fails", async () => {
    vi.mocked(getAdminArticle).mockResolvedValue(null);
    render(await EditArticlePage(params()));
    expect(screen.queryByLabelText("article")).toBeNull();
    expect(
      within(screen.getByRole("alert")).getByRole("link", {
        name: "Recharger",
      }),
    ).toHaveAttribute("href", `/admin/articles/${ID}`);
  });
});
