import Link from "next/link";
import { listAdminArticles } from "@/features/articles/adminReads";
import {
  isArticleStatus,
  STATUS_FILTERS,
  statusLabel,
} from "@/features/articles/statusLabel";
import { requireSession } from "@/features/auth/requireSession";
import { DELETED_MESSAGE } from "@/features/articles/messages";
import { FlashStatus } from "@/lib/FlashStatus";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import styles from "./page.module.css";

const LIST_PATH = "/admin/articles";
const FLASH_PARAMS = ["supprime"] as const;

function filterHref(status: string | null): string {
  return status === null ? LIST_PATH : `${LIST_PATH}?status=${status}`;
}

export default async function ArticlesPage({
  searchParams,
}: Readonly<{
  searchParams: Promise<{
    status?: string | string[];
    supprime?: string | string[];
  }>;
}>) {
  const params = await searchParams;
  const status = isArticleStatus(params.status) ? params.status : undefined;
  const session = await requireSession(filterHref(status ?? null));
  const articles = await listAdminArticles(session.token, status);

  return (
    <>
      <div className={styles.heading}>
        <h1 className={styles.title}>Articles</h1>
        <Link href={`${LIST_PATH}/nouveau`} className={styles.new}>
          Nouvel article
        </Link>
      </div>

      <FlashStatus
        message={params.supprime === "1" ? DELETED_MESSAGE : null}
        params={FLASH_PARAMS}
        className={styles.status}
      />

      <nav aria-label="Filtrer par statut" className={styles.filters}>
        <ul className={styles.filterList}>
          {STATUS_FILTERS.map((filter) => (
            <li key={filter.label}>
              <Link
                href={filterHref(filter.value)}
                className={styles.filter}
                aria-current={
                  (filter.value ?? undefined) === status ? "page" : undefined
                }
              >
                {filter.label}
              </Link>
            </li>
          ))}
        </ul>
      </nav>

      {articles === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les articles, réessayez.
          </p>
          <a href={filterHref(status ?? null)} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : articles.length === 0 ? (
        <p>Aucun article.</p>
      ) : (
        <table className={styles.table}>
          <thead>
            <tr>
              <th scope="col">Titre</th>
              <th scope="col">Statut</th>
              <th scope="col">Mis à jour</th>
            </tr>
          </thead>
          <tbody>
            {articles.map((article) => (
              <tr key={article.id}>
                <th scope="row" className={styles.cellTitle}>
                  <Link
                    href={`${LIST_PATH}/${article.id}`}
                    className={styles.link}
                  >
                    {article.title}
                  </Link>
                </th>
                <td data-label="Statut">
                  <span className={styles.badges}>
                    <span className={styles.badge} data-status={article.status}>
                      {statusLabel(article.status, article.scheduled)}
                    </span>
                    {article.hasPendingRevision ? (
                      <Link
                        href={`${LIST_PATH}/${article.id}/revision`}
                        className={styles.revisionLink}
                        aria-label={`Révision en attente : ${article.title}`}
                      >
                        <span className={styles.revision}>
                          Révision en attente
                        </span>
                      </Link>
                    ) : null}
                  </span>
                </td>
                <td data-label="Mis à jour">
                  <time dateTime={article.updatedAt}>
                    {formatFrenchDate(article.updatedAt)}
                  </time>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </>
  );
}
