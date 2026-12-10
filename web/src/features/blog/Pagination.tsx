import Link from "next/link";
import styles from "./Pagination.module.css";

type Props = Readonly<{
  page: number;
  pageCount: number;
  /** URL de la page `n`. */
  hrefFor: (page: number) => string;
}>;

export function Pagination({ page, pageCount, hrefFor }: Props) {
  if (pageCount <= 1) {
    return null;
  }
  const pages = Array.from({ length: pageCount }, (_, i) => i + 1);

  return (
    <nav aria-label="Pagination" className={styles.nav}>
      <ul className={styles.list}>
        {page > 1 ? (
          <li>
            <Link className={styles.link} href={hrefFor(page - 1)} rel="prev">
              Précédent
            </Link>
          </li>
        ) : null}
        {pages.map((n) => (
          <li key={n}>
            <Link
              className={styles.link}
              href={hrefFor(n)}
              aria-current={n === page ? "page" : undefined}
              aria-label={`Page ${n}`}
            >
              {n}
            </Link>
          </li>
        ))}
        {page < pageCount ? (
          <li>
            <Link className={styles.link} href={hrefFor(page + 1)} rel="next">
              Suivant
            </Link>
          </li>
        ) : null}
      </ul>
    </nav>
  );
}
