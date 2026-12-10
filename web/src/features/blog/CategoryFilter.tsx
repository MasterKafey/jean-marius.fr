import Link from "next/link";
import type { CategoryView } from "./getCategories";
import styles from "./CategoryFilter.module.css";

type Props = Readonly<{
  categories: readonly CategoryView[];
  /** Slug de la categorie affichee ; absent sur la liste complete. */
  current?: string;
}>;

export function CategoryFilter({ categories, current }: Props) {
  if (categories.length === 0) {
    return null;
  }
  return (
    <nav aria-label="Catégories" className={styles.nav}>
      <ul className={styles.list}>
        <li>
          <Link
            className={styles.link}
            href="/articles"
            aria-current={current === undefined ? "page" : undefined}
          >
            Tous
          </Link>
        </li>
        {categories.map((category) => (
          <li key={category.slug}>
            <Link
              className={styles.link}
              href={`/articles/categorie/${category.slug}`}
              aria-current={category.slug === current ? "page" : undefined}
            >
              {category.name} ({category.articleCount})
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
