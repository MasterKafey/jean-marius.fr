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
            <a className={styles.link} href={hrefFor(page - 1)} rel="prev">
              Précédent
            </a>
          </li>
        ) : null}
        {pages.map((n) => (
          <li key={n}>
            <a
              className={styles.link}
              href={hrefFor(n)}
              aria-current={n === page ? "page" : undefined}
              aria-label={`Page ${n}`}
            >
              {n}
            </a>
          </li>
        ))}
        {page < pageCount ? (
          <li>
            <a className={styles.link} href={hrefFor(page + 1)} rel="next">
              Suivant
            </a>
          </li>
        ) : null}
      </ul>
    </nav>
  );
}
