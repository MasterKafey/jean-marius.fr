// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { getArticle } from "@/features/blog/getArticle";
import { getArticles } from "@/features/blog/getArticles";
import { getCategories } from "@/features/blog/getCategories";
import ArticleError from "./error";
import ArticlePage, {
  generateMetadata as articleMetadata,
} from "./[slug]/page";
import CategoryPage, {
  generateMetadata as categoryMetadata,
} from "./categorie/[slug]/page";
import ArticlesPage, { generateMetadata as listMetadata } from "./page";

vi.mock("next/server", () => ({ connection: vi.fn(async () => {}) }));
vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
  permanentRedirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT:${url}`);
  }),
}));
vi.mock("@/features/blog/getArticle", () => ({ getArticle: vi.fn() }));
vi.mock("@/features/blog/getArticles", () => ({ getArticles: vi.fn() }));
vi.mock("@/features/blog/getCategories", () => ({ getCategories: vi.fn() }));

const summary = {
  slug: "mon-article",
  title: "Mon article",
  description: "Une description.",
  category: { slug: "architecture", name: "Architecture" },
  cover: null,
  publishedAt: "2026-04-18T09:30:00+02:00",
  updatedAt: "2026-04-19T10:00:00+02:00",
};
const pageOf = (items = [summary], over = {}) => ({
  items,
  page: 1,
  pageSize: 10,
  total: items.length,
  ...over,
});
const categories = [
  { slug: "architecture", name: "Architecture", articleCount: 1 },
];
const article = {
  ...summary,
  seoTitle: null,
  body: "# Titre\n\nCorps du texte.",
};

beforeEach(() => {
  vi.stubEnv("SITE_URL", "https://jean-marius.fr");
  vi.mocked(getCategories).mockResolvedValue(categories);
  vi.spyOn(console, "error").mockImplementation(() => {});
});
afterEach(cleanup);

const search = (page?: string | string[]) => Promise.resolve({ page });

describe("articles list page", () => {
  it("is titled Articles and canonical on /articles", async () => {
    const metadata = await listMetadata({ searchParams: search() });
    expect(metadata.title).toBe("Articles");
    expect(metadata.alternates?.canonical).toBe(
      "https://jean-marius.fr/articles",
    );
  });

  it("renders the articles, the category filter and the pagination", async () => {
    vi.mocked(getArticles).mockResolvedValue(pageOf([summary], { total: 12 }));
    render(await ArticlesPage({ searchParams: search("1") }));
    expect(
      screen.getByRole("heading", { level: 1, name: "Articles" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("heading", { level: 2, name: "Mon article" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Architecture (1)" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("navigation", { name: "Pagination" }),
    ).toBeInTheDocument();
  });

  it("list shows unavailable message when API is down", async () => {
    vi.mocked(getArticles).mockResolvedValue(null);
    vi.mocked(getCategories).mockResolvedValue(null);
    render(await ArticlesPage({ searchParams: search() }));
    expect(
      screen.getByText("Les articles sont momentanément indisponibles."),
    ).toBeInTheDocument();
  });

  it("shows the empty message when there is no article", async () => {
    vi.mocked(getArticles).mockResolvedValue(pageOf([], { total: 0 }));
    render(await ArticlesPage({ searchParams: search() }));
    expect(
      screen.getByText("Aucun article pour le moment."),
    ).toBeInTheDocument();
  });

  it.each([
    ["0"],
    ["-1"],
    ["abc"],
    ["1.5"],
    ["1e3"],
    [" 2"],
    [""],
    ["99999999999"],
  ])(
    "falls back to page 1 for the invalid page %j, without calling the API with it",
    async (raw) => {
      vi.mocked(getArticles).mockResolvedValue(pageOf());
      render(await ArticlesPage({ searchParams: search(raw) }));
      expect(getArticles).toHaveBeenCalledWith({ page: 1 });
    },
  );

  it("falls back to page 1 for a repeated page parameter", async () => {
    vi.mocked(getArticles).mockResolvedValue(pageOf());
    render(await ArticlesPage({ searchParams: search(["2", "3"]) }));
    expect(getArticles).toHaveBeenCalledWith({ page: 1 });
  });

  it("passes a valid page to the API", async () => {
    vi.mocked(getArticles).mockResolvedValue(
      pageOf([summary], { page: 3, total: 25 }),
    );
    render(await ArticlesPage({ searchParams: search("3") }));
    expect(getArticles).toHaveBeenCalledWith({ page: 3 });
  });

  it("404s on a page beyond the last one", async () => {
    vi.mocked(getArticles).mockResolvedValue(
      pageOf([], { page: 9, total: 12 }),
    );
    await expect(ArticlesPage({ searchParams: search("9") })).rejects.toThrow(
      "NEXT_NOT_FOUND",
    );
  });
});

describe("canonical of paginated listings", () => {
  const params = Promise.resolve({ slug: "architecture" });
  const base = "https://jean-marius.fr/articles";
  const catBase = "https://jean-marius.fr/articles/categorie/architecture";

  it.each([
    [undefined, base, catBase],
    ["1", base, catBase],
    ["2", `${base}?page=2`, `${catBase}?page=2`],
    ["abc", base, catBase],
    ["0", base, catBase],
  ])("page %s", async (page, list, category) => {
    expect(
      (await listMetadata({ searchParams: search(page) })).alternates
        ?.canonical,
    ).toBe(list);
    expect(
      (await categoryMetadata({ params, searchParams: search(page) }))
        .alternates?.canonical,
    ).toBe(category);
  });
});

describe("category page", () => {
  const params = Promise.resolve({ slug: "architecture" });

  it("is titled by its category name", async () => {
    await expect(
      categoryMetadata({ params, searchParams: search() }),
    ).resolves.toEqual({
      title: "Architecture",
      alternates: {
        canonical: "https://jean-marius.fr/articles/categorie/architecture",
      },
    });
  });

  it("renders the category's articles under its name", async () => {
    vi.mocked(getArticles).mockResolvedValue(pageOf());
    render(await CategoryPage({ params, searchParams: search() }));
    expect(
      screen.getByRole("heading", { level: 1, name: "Architecture" }),
    ).toBeInTheDocument();
    expect(getArticles).toHaveBeenCalledWith({
      page: 1,
      category: "architecture",
    });
    expect(
      screen.getByRole("link", { name: "Architecture (1)" }),
    ).toHaveAttribute("aria-current", "page");
  });

  it("category page 404s for an unknown category", async () => {
    vi.mocked(getArticles).mockResolvedValue("not_found");
    await expect(
      CategoryPage({
        params: Promise.resolve({ slug: "inconnue" }),
        searchParams: search(),
      }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
  });

  it("shows the unavailable message when the API is down", async () => {
    vi.mocked(getArticles).mockResolvedValue(null);
    render(await CategoryPage({ params, searchParams: search() }));
    expect(
      screen.getByText("Les articles sont momentanément indisponibles."),
    ).toBeInTheDocument();
  });
});

describe("article page", () => {
  const params = (slug: string) => Promise.resolve({ slug });

  it("renders the article with a single h1 and shifted Markdown headings", async () => {
    vi.mocked(getArticle).mockResolvedValue(article);
    render(await ArticlePage({ params: params("mon-article") }));
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Mon article",
    );
    expect(
      screen.getByRole("heading", { level: 2, name: "Titre" }),
    ).toBeInTheDocument();
    expect(screen.getByText("Corps du texte.")).toBeInTheDocument();
    expect(screen.getByText("18 avril 2026").tagName).toBe("TIME");
  });

  it("embeds a BlogPosting JSON-LD", async () => {
    vi.mocked(getArticle).mockResolvedValue(article);
    render(await ArticlePage({ params: params("mon-article") }));
    const scripts = document.querySelectorAll(
      'script[type="application/ld+json"]',
    );
    expect(scripts).toHaveLength(1);
    const data = JSON.parse(scripts[0]?.textContent ?? "");
    expect(data["@type"]).toBe("BlogPosting");
    expect(data.headline).toBe("Mon article");
  });

  it("renders no cover outside the site's media", async () => {
    vi.mocked(getArticle).mockResolvedValue({
      ...article,
      cover: { url: "https://example.com/x.png", alt: "Piège" },
    });
    render(await ArticlePage({ params: params("mon-article") }));
    expect(screen.queryByRole("img", { name: "Piège" })).toBeNull();
  });

  it("article page redirects permanently from a former slug", async () => {
    vi.mocked(getArticle).mockResolvedValue(article);
    await expect(
      ArticlePage({ params: params("ancien-slug") }),
    ).rejects.toThrow("NEXT_REDIRECT:/articles/mon-article");
  });

  it("encodes the slug in the permanent redirect", async () => {
    vi.mocked(getArticle).mockResolvedValue({ ...article, slug: "a-b" });
    await expect(ArticlePage({ params: params("x") })).rejects.toThrow(
      "NEXT_REDIRECT:/articles/a-b",
    );
  });

  it("article page renders 404 for missing article", async () => {
    vi.mocked(getArticle).mockResolvedValue("not_found");
    await expect(ArticlePage({ params: params("absent") })).rejects.toThrow(
      "NEXT_NOT_FOUND",
    );
  });

  it("throws when the API is down, so error.tsx renders instead of a 404", async () => {
    vi.mocked(getArticle).mockResolvedValue(null);
    await expect(
      ArticlePage({ params: params("mon-article") }),
    ).rejects.toThrow("Articles API unavailable");
  });

  it("uses the seoTitle as is, else the title, and the description in metadata", async () => {
    vi.mocked(getArticle).mockResolvedValue({
      ...article,
      seoTitle: "Titre SEO",
    });
    await expect(articleMetadata({ params: params("a") })).resolves.toEqual({
      title: { absolute: "Titre SEO" },
      description: "Une description.",
      alternates: { canonical: "https://jean-marius.fr/articles/mon-article" },
    });
    vi.mocked(getArticle).mockResolvedValue(article);
    await expect(articleMetadata({ params: params("b") })).resolves.toEqual({
      title: "Mon article",
      description: "Une description.",
      alternates: { canonical: "https://jean-marius.fr/articles/mon-article" },
    });
  });

  it("points the canonical at the current slug, not a former one", async () => {
    vi.mocked(getArticle).mockResolvedValue(article);
    const metadata = await articleMetadata({ params: params("ancien-slug") });
    expect(metadata.alternates?.canonical).toBe(
      "https://jean-marius.fr/articles/mon-article",
    );
  });

  it("falls back to a generic title in metadata when the article is unavailable", async () => {
    vi.mocked(getArticle).mockResolvedValue("not_found");
    await expect(articleMetadata({ params: params("c") })).resolves.toEqual({
      title: "Articles",
    });
  });
});

describe("articles error boundary", () => {
  it("shows a heading, the unavailable message and calls retry (re-fetch), not reset", () => {
    const retry = vi.fn();
    render(<ArticleError error={new Error("x")} retry={retry} />);
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Les articles sont momentanément indisponibles.",
    );
    screen.getByRole("button", { name: "Réessayer" }).click();
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Articles indisponibles",
    );
    expect(retry).toHaveBeenCalledTimes(1);
  });
});
