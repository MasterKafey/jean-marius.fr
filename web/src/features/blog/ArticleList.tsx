import { ArticleCard } from "./ArticleCard";
import { CategoryFilter } from "./CategoryFilter";
import { Pagination } from "./Pagination";
import type { ArticlePage } from "./getArticles";
import type { CategoryView } from "./getCategories";
import p from "@/features/site/page.module.css";
import styles from "./ArticleList.module.css";

export const UNAVAILABLE_MESSAGE =
  "Les articles sont momentanément indisponibles.";

type Props = Readonly<{
  title: string;
  /** `null` : API en panne. */
  data: ArticlePage | null;
  /** `null` : API en panne, le filtre est alors omis. */
  categories: readonly CategoryView[] | null;
  currentCategory?: string;
  /** Chemin sans query : `/articles` ou `/articles/categorie/<slug>`. */
  basePath: string;
}>;

/** Numero de page de la query, ou 1 si absent ou invalide (entier >= 1). */
export function parsePage(raw: string | string[] | undefined): number {
  if (typeof raw !== "string" || !/^[1-9]\d{0,5}$/.test(raw)) {
    return 1;
  }
  return Number(raw);
}

/** Chemin canonique d'une liste paginee : `?page=N` seulement pour N > 1. */
export function paginatedPath(
  basePath: string,
  raw: string | string[] | undefined,
): string {
  const page = parsePage(raw);
  return page > 1 ? `${basePath}?page=${page}` : basePath;
}

export function ArticleList({
  title,
  data,
  categories,
  currentCategory,
  basePath,
}: Props) {
  const pageCount = data ? Math.ceil(data.total / data.pageSize) : 0;

  return (
    <main id="contenu" className={p.main}>
      <div className={p.header}>
        <h1 className={p.title}>{title}</h1>
      </div>
      {categories ? (
        <CategoryFilter categories={categories} current={currentCategory} />
      ) : null}
      {data === null ? (
        <p role="status" className={p.muted}>
          {UNAVAILABLE_MESSAGE}
        </p>
      ) : data.items.length === 0 ? (
        <p className={p.muted}>Aucun article pour le moment.</p>
      ) : (
        <>
          <ul className={styles.list}>
            {data.items.map((article) => (
              <li key={article.slug}>
                <ArticleCard article={article} />
              </li>
            ))}
          </ul>
          <Pagination
            page={data.page}
            pageCount={pageCount}
            hrefFor={(n) => (n === 1 ? basePath : `${basePath}?page=${n}`)}
          />
        </>
      )}
    </main>
  );
}
