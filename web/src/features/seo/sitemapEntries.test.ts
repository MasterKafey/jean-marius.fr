import { beforeEach, describe, expect, it, vi } from "vitest";

const getArticles = vi.fn();
const getCaseStudies = vi.fn();
const getCategories = vi.fn();

vi.mock("@/features/blog/getArticles", () => ({
  getArticles: (...args: unknown[]) => getArticles(...args),
}));
vi.mock("@/features/portfolio/getCaseStudies", () => ({
  getCaseStudies: () => getCaseStudies(),
}));
vi.mock("@/features/blog/getCategories", () => ({
  getCategories: () => getCategories(),
}));

import { sitemapEntries } from "./sitemapEntries";

const ORIGIN = "https://exemple.test";

function article(n: number, extra: Record<string, string> = {}) {
  return {
    slug: `article-${n}`,
    publishedAt: "2026-01-01T00:00:00+00:00",
    updatedAt: `2026-02-${String(n).padStart(2, "0")}T00:00:00+00:00`,
    ...extra,
  };
}

function articlePages(count: number, pageSize = 10) {
  const all = Array.from({ length: count }, (_, i) => article(i + 1));
  return ({ page = 1 }: { page?: number } = {}) => {
    const items = all.slice((page - 1) * pageSize, page * pageSize);
    return Promise.resolve({ items, page, pageSize, total: count });
  };
}

beforeEach(() => {
  vi.stubEnv("SITE_URL", ORIGIN);
  getArticles.mockReset();
  getCaseStudies.mockReset();
  getCategories.mockReset();
  getArticles.mockImplementation(articlePages(12));
  getCaseStudies.mockResolvedValue([
    {
      slug: "etude-a",
      publishedAt: "2026-01-01T00:00:00+00:00",
      updatedAt: "2026-03-01T00:00:00+00:00",
    },
  ]);
  getCategories.mockResolvedValue([
    { slug: "cat-a", name: "A", articleCount: 2 },
  ]);
});

describe("sitemapEntries", () => {
  it("contient les 7 pages fixes, la home en forme canonique", async () => {
    const urls = (await sitemapEntries()).map((e) => e.url);
    for (const path of [
      "/offre",
      "/realisations",
      "/articles",
      "/a-propos",
      "/contact",
      "/mentions-legales",
    ]) {
      expect(urls).toContain(`${ORIGIN}${path}`);
    }
    expect(urls).toContain(`${ORIGIN}/`);
  });

  it("n'invente pas de date pour les pages fixes", async () => {
    const entries = await sitemapEntries();
    const fixed = entries.find((e) => e.url === `${ORIGIN}/offre`);
    expect(fixed?.lastModified).toBeUndefined();
  });

  it("liste les 12 articles répartis sur 2 pages, avec leur updatedAt", async () => {
    const entries = await sitemapEntries();
    expect(getArticles).toHaveBeenCalledTimes(2);
    for (let n = 1; n <= 12; n++) {
      const e = entries.find(
        (x) => x.url === `${ORIGIN}/articles/article-${n}`,
      );
      expect(e?.lastModified).toBe(article(n).updatedAt);
    }
  });

  it("utilise publishedAt quand il dépasse updatedAt (publication programmée)", async () => {
    getArticles.mockImplementation(() =>
      Promise.resolve({
        items: [
          article(1, {
            publishedAt: "2026-06-01T00:00:00+00:00",
            updatedAt: "2026-02-01T00:00:00+00:00",
          }),
        ],
        page: 1,
        pageSize: 10,
        total: 1,
      }),
    );
    getCaseStudies.mockResolvedValue([
      {
        slug: "etude-b",
        publishedAt: "2026-07-01T00:00:00+00:00",
        updatedAt: "2026-03-01T00:00:00+00:00",
      },
    ]);
    const entries = await sitemapEntries();
    expect(
      entries.find((e) => e.url === `${ORIGIN}/articles/article-1`)
        ?.lastModified,
    ).toBe("2026-06-01T00:00:00+00:00");
    expect(
      entries.find((e) => e.url === `${ORIGIN}/realisations/etude-b`)
        ?.lastModified,
    ).toBe("2026-07-01T00:00:00+00:00");
  });

  it("place chaque étude de cas sous /realisations/<slug>", async () => {
    const urls = (await sitemapEntries()).map((e) => e.url);
    expect(urls).toContain(`${ORIGIN}/realisations/etude-a`);
  });

  it("place chaque catégorie sous /articles/categorie/<slug>", async () => {
    const urls = (await sitemapEntries()).map((e) => e.url);
    expect(urls).toContain(`${ORIGIN}/articles/categorie/cat-a`);
  });

  it("rejette si la page 2 des articles échoue", async () => {
    getArticles.mockImplementation(({ page = 1 }: { page?: number } = {}) =>
      page === 2 ? Promise.resolve(null) : articlePages(12)({ page }),
    );
    await expect(sitemapEntries()).rejects.toThrow();
  });

  it("rejette si les études de cas ou les catégories échouent", async () => {
    getCaseStudies.mockResolvedValue(null);
    await expect(sitemapEntries()).rejects.toThrow();
    getCaseStudies.mockResolvedValue([]);
    getCategories.mockResolvedValue(null);
    await expect(sitemapEntries()).rejects.toThrow();
  });

  it("n'expose ni /admin ni double barre", async () => {
    for (const { url } of await sitemapEntries()) {
      expect(url).not.toContain("/admin");
      expect(url.replace("://", "")).not.toContain("//");
    }
  });
});
