import Link from "next/link";
import { requireSession } from "@/features/auth/requireSession";
import { listAdminPages } from "@/features/pages-admin/adminReads";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import styles from "../articles/page.module.css";

const LIST_PATH = "/admin/pages";

/** Les quatre pages fixes, avec « Révision en attente » quand l'agent en a propose une. */
export default async function PagesPage() {
  const session = await requireSession(LIST_PATH);
  const pages = await listAdminPages(session.token);

  return (
    <>
      <div className={styles.heading}>
        <h1 className={styles.title}>Pages</h1>
      </div>

      {pages === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les pages, réessayez.
          </p>
          <Link href={LIST_PATH} className={styles.reload}>
            Recharger
          </Link>
        </div>
      ) : (
        <table className={styles.table}>
          <thead>
            <tr>
              <th scope="col">Page</th>
              <th scope="col">Statut</th>
              <th scope="col">Mis à jour</th>
            </tr>
          </thead>
          <tbody>
            {pages.map((page) => (
              <tr key={page.key}>
                <th scope="row" className={styles.cellTitle}>
                  <Link
                    href={`${LIST_PATH}/${page.key}`}
                    className={styles.link}
                  >
                    {page.label}
                  </Link>
                </th>
                <td data-label="Statut">
                  {page.hasPendingRevision ? (
                    <Link
                      href={`${LIST_PATH}/${page.key}/revision`}
                      className={styles.revisionLink}
                      aria-label={`Révision en attente : ${page.label}`}
                    >
                      <span className={styles.revision}>
                        Révision en attente
                      </span>
                    </Link>
                  ) : (
                    "En ligne"
                  )}
                </td>
                <td data-label="Mis à jour">
                  <time dateTime={page.updatedAt}>
                    {formatFrenchDate(page.updatedAt)}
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
