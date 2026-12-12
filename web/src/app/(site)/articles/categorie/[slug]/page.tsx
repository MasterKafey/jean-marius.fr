import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { connection } from "next/server";
import { cache } from "react";
import {
  ArticleList,
  paginatedPath,
  parsePage,
} from "@/features/blog/ArticleList";
import { getArticles } from "@/features/blog/getArticles";
import { getCategories } from "@/features/blog/getCategories";
import { pageMetadata } from "@/features/seo/siteConfig";

type Props = Readonly<{
  params: Promise<{ slug: string }>;
  searchParams: Promise<{ page?: string | string[] }>;
}>;

// Dedoublonne la lecture entre generateMetadata et la page.
const loadCategories = cache(getCategories);

export async function generateMetadata({
  params,
  searchParams,
}: Pick<Props, "params" | "searchParams">): Promise<Metadata> {
  await connection();
  const { slug } = await params;
  const categories = await loadCategories();
  const name = categories?.find((c) => c.slug === slug)?.name;
  // Canonique auto-referente : `?page=N` des que N > 1.
  const path = paginatedPath(
    `/articles/categorie/${encodeURIComponent(slug)}`,
    (await searchParams).page,
  );
  return pageMetadata(path, { title: name ?? "Articles" });
}

export default async function CategoryArticlesPage({
  params,
  searchParams,
}: Props) {
  await connection();
  const { slug } = await params;
  const page = parsePage((await searchParams).page);
  const [result, categories] = await Promise.all([
    getArticles({ page, category: slug }),
    loadCategories(),
  ]);

  // L'API repond 404 pour une categorie inconnue.
  if (result === "not_found") {
    notFound();
  }
  if (result && result.items.length === 0 && result.total > 0) {
    notFound();
  }

  const name = categories?.find((c) => c.slug === slug)?.name ?? slug;

  return (
    <ArticleList
      title={name}
      data={result}
      categories={categories}
      currentCategory={slug}
      basePath={`/articles/categorie/${slug}`}
    />
  );
}
