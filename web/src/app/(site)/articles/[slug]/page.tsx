import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { connection } from "next/server";
import Link from "next/link";
import { cache } from "react";
import { getArticle } from "@/features/blog/getArticle";
import { Markdown } from "@/features/blog/Markdown";
import { JsonLd } from "@/features/seo/JsonLd";
import { blogPostingLd } from "@/features/seo/structuredData";
import { pageMetadata } from "@/features/seo/siteConfig";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import { safeImageUrl } from "@/features/blog/markdownUrls";
import styles from "./page.module.css";

type Props = Readonly<{ params: Promise<{ slug: string }> }>;

// Dedoublonne la lecture entre generateMetadata et la page.
const loadArticle = cache(getArticle);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  await connection();
  const { slug } = await params;
  const article = await loadArticle(slug);
  if (article === null || article === "not_found") {
    return { title: "Articles" };
  }
  // Le slug courant, meme si la requete utilisait un ancien slug.
  return pageMetadata(`/articles/${encodeURIComponent(article.slug)}`, {
    title: article.seoTitle ?? article.title,
    description: article.description,
  });
}

export default async function ArticlePage({ params }: Props) {
  await connection();
  const { slug } = await params;
  const article = await loadArticle(slug);

  if (article === "not_found") {
    notFound();
  }
  if (article === null) {
    // Un composant serveur ne peut pas fixer le statut : lever l'erreur laisse
    // `app/(site)/articles/error.tsx` afficher le message, avec un statut 5xx tant que
    // la reponse n'a pas commence a etre diffusee (et non un 200 trompeur).
    // Attention : un `loading.tsx` ou une frontiere Suspense au-dessus de cette
    // page demarrerait la diffusion avant la lecture de l'API et transformerait
    // ce 500 en 200 (les robots n'y verraient plus une panne a reessayer).
    throw new Error("Articles API unavailable");
  }
  if (slug !== article.slug) {
    permanentRedirect(`/articles/${encodeURIComponent(article.slug)}`);
  }
  // Seules les images du site sont rendues, quoi que la base contienne.
  const cover = article.cover ? safeImageUrl(article.cover.url) : "";

  return (
    <main id="contenu" className={styles.main}>
      <JsonLd data={blogPostingLd(article)} />
      <article>
        <header className={styles.header}>
          <p className={styles.meta}>
            <Link
              className={styles.category}
              href={`/articles/categorie/${article.category.slug}`}
            >
              {article.category.name}
            </Link>{" "}
            <time dateTime={article.publishedAt}>
              {formatFrenchDate(article.publishedAt)}
            </time>
          </p>
          <h1 className={styles.title}>{article.title}</h1>
          <p className={styles.description}>{article.description}</p>
          {cover ? (
            // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
            <img
              className={styles.cover}
              src={cover}
              alt={article.cover?.alt}
            />
          ) : null}
        </header>
        <Markdown source={article.body} />
      </article>
    </main>
  );
}
