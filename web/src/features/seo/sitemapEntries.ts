import "server-only";
import type { MetadataRoute } from "next";
import { getArticles } from "@/features/blog/getArticles";
import { getCategories } from "@/features/blog/getCategories";
import { getCaseStudies } from "@/features/portfolio/getCaseStudies";
import { canonical } from "./siteConfig";

const FIXED_PATHS = [
  "/",
  "/offre",
  "/realisations",
  "/articles",
  "/a-propos",
  "/contact",
  "/mentions-legales",
];

/** Le plus tardif de `updatedAt` et `publishedAt` : une publication programmee ne touche pas `updatedAt`. */
function lastModified(item: {
  updatedAt: string;
  publishedAt: string;
}): string {
  return Date.parse(item.publishedAt) > Date.parse(item.updatedAt)
    ? item.publishedAt
    : item.updatedAt;
}

/**
 * Toutes les URL publiques. Leve une erreur si une lecture de l'API echoue :
 * un sitemap partiel ferait croire aux moteurs que le reste a disparu.
 */
export async function sitemapEntries(): Promise<MetadataRoute.Sitemap> {
  const [first, caseStudies, categories] = await Promise.all([
    getArticles({ page: 1 }),
    getCaseStudies(),
    getCategories(),
  ]);
  if (!first || first === "not_found") {
    throw new Error("sitemap: lecture des articles impossible");
  }
  if (!caseStudies)
    throw new Error("sitemap: lecture des etudes de cas impossible");
  if (!categories)
    throw new Error("sitemap: lecture des categories impossible");

  const articles = [...first.items];
  const pageCount = Math.ceil(first.total / first.pageSize);
  for (let page = 2; page <= pageCount; page++) {
    const next = await getArticles({ page });
    if (!next || next === "not_found") {
      throw new Error(
        `sitemap: lecture de la page ${page} des articles impossible`,
      );
    }
    articles.push(...next.items);
  }

  return [
    ...FIXED_PATHS.map((path) => ({ url: canonical(path) })),
    ...articles.map((a) => ({
      url: canonical(`/articles/${a.slug}`),
      lastModified: lastModified(a),
    })),
    ...caseStudies.map((c) => ({
      url: canonical(`/realisations/${c.slug}`),
      lastModified: lastModified(c),
    })),
    ...categories.map((c) => ({
      url: canonical(`/articles/categorie/${c.slug}`),
    })),
  ];
}
