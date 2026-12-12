import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { connection } from "next/server";
import {
  ArticleList,
  paginatedPath,
  parsePage,
} from "@/features/blog/ArticleList";
import { getArticles } from "@/features/blog/getArticles";
import { getCategories } from "@/features/blog/getCategories";
import { pageMetadata } from "@/features/seo/siteConfig";

export async function generateMetadata({
  searchParams,
}: Readonly<{
  searchParams: Promise<{ page?: string | string[] }>;
}>): Promise<Metadata> {
  // `SITE_URL` est lue a la requete : jamais d'evaluation au build.
  await connection();
  return pageMetadata(paginatedPath("/articles", (await searchParams).page), {
    title: "Articles",
    description:
      "Les articles de Jean Marius sur l'ingénierie assistée par agents.",
  });
}

export default async function ArticlesPage({
  searchParams,
}: Readonly<{ searchParams: Promise<{ page?: string | string[] }> }>) {
  // La planification doit etre en direct : jamais de rendu fige au build.
  await connection();
  // Une page invalide retombe sur 1 sans appeler l'API avec une valeur douteuse.
  const page = parsePage((await searchParams).page);
  const [result, categories] = await Promise.all([
    getArticles({ page }),
    getCategories(),
  ]);
  const data = result === "not_found" ? null : result;

  if (data && data.items.length === 0 && data.total > 0) {
    notFound(); // page au-dela de la derniere
  }

  return (
    <ArticleList
      title="Articles"
      data={data}
      categories={categories}
      basePath="/articles"
    />
  );
}
