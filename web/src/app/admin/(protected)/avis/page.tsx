import Link from "next/link";
import { requireSession } from "@/features/auth/requireSession";
import { listAdminReviews } from "@/features/reviews-admin/adminReads";
import {
  SOURCE_LABELS,
  truncateReviewText,
} from "@/features/reviews-admin/fields";
import { REVIEW_DELETED_MESSAGE } from "@/features/reviews-admin/messages";
import { SelectionToggle } from "@/features/reviews-admin/SelectionToggle";
import { FlashStatus } from "@/lib/FlashStatus";
import styles from "../articles/page.module.css";

const LIST_PATH = "/admin/avis";
const FLASH_PARAMS = ["supprime"] as const;

/** Rechargement par une vraie navigation : l'alerte propose de relire la liste. */
function reloadHref(): string {
  return LIST_PATH;
}

/** Avis clients : texte, auteur, source, etat d'affichage (en texte) et son bouton. */
export default async function ReviewsPage({
  searchParams,
}: Readonly<{
  searchParams: Promise<{ supprime?: string | string[] }>;
}>) {
  const params = await searchParams;
  const session = await requireSession(LIST_PATH);
  const reviews = await listAdminReviews(session.token);

  return (
    <>
      <div className={styles.heading}>
        <h1 className={styles.title}>Avis</h1>
        <Link href={`${LIST_PATH}/nouveau`} className={styles.new}>
          Nouvel avis
        </Link>
      </div>

      <FlashStatus
        message={params.supprime === "1" ? REVIEW_DELETED_MESSAGE : null}
        params={FLASH_PARAMS}
        className={styles.status}
      />

      {reviews === null ? (
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire les avis, réessayez.
          </p>
          <a href={reloadHref()} className={styles.reload}>
            Recharger
          </a>
        </div>
      ) : reviews.length === 0 ? (
        <p>Aucun avis.</p>
      ) : (
        <table className={styles.table}>
          <thead>
            <tr>
              <th scope="col">Avis</th>
              <th scope="col">Auteur</th>
              <th scope="col">Source</th>
              <th scope="col">Affichage</th>
            </tr>
          </thead>
          <tbody>
            {reviews.map((review) => (
              <tr key={review.id}>
                <th scope="row" className={styles.cellTitle}>
                  <span>{truncateReviewText(review.content.text)}</span>{" "}
                  <Link
                    href={`${LIST_PATH}/${review.id}`}
                    className={styles.link}
                    aria-label={`Modifier l'avis de ${review.content.author}`}
                  >
                    Modifier
                  </Link>
                </th>
                <td data-label="Auteur">{review.content.author}</td>
                <td data-label="Source">
                  {SOURCE_LABELS[review.content.source]}
                </td>
                <td data-label="Affichage">
                  <SelectionToggle
                    id={review.id}
                    version={review.version}
                    selected={review.selected}
                    role={session.role}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </>
  );
}
