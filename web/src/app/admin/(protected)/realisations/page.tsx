import Link from "next/link";
import {
  isArticleStatus,
  STATUS_FILTERS,
  statusLabel,
} from "@/features/articles/statusLabel";
import { requireSession } from "@/features/auth/requireSession";
import { listAdminCaseStudies } from "@/features/portfolio-admin/adminReads";
import { CASE_STUDY_DELETED_MESSAGE } from "@/features/portfolio-admin/messages";
import { FlashStatus } from "@/lib/FlashStatus";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import styles from "../articles/page.module.css";

const LIST_PATH = "/admin/realisations";
const FLASH_PARAMS = ["supprime"] as const;

function filterHref(status: string | null): string {
  return status === null ? LIST_PATH : `${LIST_PATH}?status=${status}`;
}

/** Etudes de cas, filtrables par statut, comme la liste des articles. */
export default async function CaseStudiesPage({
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
  const caseStudies = await listAdminCaseStudies(session.token, status);

  return (
    <>
      <div className={styles.heading}>
        <h1 className={styles.title}>Réalisations</h1>
        <Link href={`${LIST_PATH}/nouveau`} className={styles.new}>
          Nouvelle étude de cas
        </Link>
      </div>

      <FlashStatus
        message={params.supprime === "1" ? CASE_STUDY_DELETED_MESSAGE : null}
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

      {caseStudies === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les études de cas, réessayez.
          </p>
          <a href={filterHref(status ?? null)} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : caseStudies.length === 0 ? (
        <p>Aucune étude de cas.</p>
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
            {caseStudies.map((study) => (
              <tr key={study.id}>
                <th scope="row" className={styles.cellTitle}>
                  <Link
                    href={`${LIST_PATH}/${study.id}`}
                    className={styles.link}
                  >
                    {study.title}
                  </Link>
                </th>
                <td data-label="Statut">
                  <span className={styles.badges}>
                    <span className={styles.badge} data-status={study.status}>
                      {statusLabel(study.status, study.scheduled)}
                    </span>
                    {study.hasPendingRevision ? (
                      <Link
                        href={`${LIST_PATH}/${study.id}/revision`}
                        className={styles.revisionLink}
                        aria-label={`Révision en attente : ${study.title}`}
                      >
                        <span className={styles.revision}>
                          Révision en attente
                        </span>
                      </Link>
                    ) : null}
                  </span>
                </td>
                <td data-label="Mis à jour">
                  <time dateTime={study.updatedAt}>
                    {formatFrenchDate(study.updatedAt)}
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
