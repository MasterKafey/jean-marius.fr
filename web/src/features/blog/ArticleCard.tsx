import Link from "next/link";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import type { ArticleSummary } from "./getArticles";
import styles from "./ArticleCard.module.css";

export function ArticleCard({
  article,
}: Readonly<{ article: ArticleSummary }>) {
  return (
    <article className={styles.card}>
      {article.cover ? (
        // Le public ne fournit pas width/height : le ratio fixe evite le CLS.
        // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
        <img
          className={styles.cover}
          src={article.cover.url}
          alt={article.cover.alt}
          loading="lazy"
        />
      ) : null}
      <div className={styles.body}>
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
        <h2 className={styles.title}>
          <Link href={`/articles/${article.slug}`}>{article.title}</Link>
        </h2>
        <p className={styles.description}>{article.description}</p>
      </div>
    </article>
  );
}
