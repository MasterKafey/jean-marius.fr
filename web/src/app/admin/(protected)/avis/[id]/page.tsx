import Link from "next/link";
import { notFound } from "next/navigation";
import { UnsavedChangesProvider } from "@/features/articles/unsavedChanges";
import { requireSession } from "@/features/auth/requireSession";
import { getAdminReview } from "@/features/reviews-admin/adminReads";
import { DeleteReview } from "@/features/reviews-admin/DeleteReview";
import { toReviewValues } from "@/features/reviews-admin/fields";
import { REVIEW_SAVED_MESSAGE } from "@/features/reviews-admin/messages";
import { ReviewForm } from "@/features/reviews-admin/ReviewForm";
import { SelectionToggle } from "@/features/reviews-admin/SelectionToggle";
import { ClearFlash } from "@/lib/ClearFlash";
import { UUID } from "@/lib/uuid";
import styles from "../../articles/page.module.css";

/** Drapeau d'URL pose apres une creation, efface une fois affiche. */
const FLASH_PARAMS = ["cree"] as const;

/** Edition d'un avis, son affichage sur le site et sa suppression (Jean seul). */
export default async function EditReviewPage({
  params,
  searchParams,
}: Readonly<{
  params: Promise<{ id: string }>;
  searchParams: Promise<{ cree?: string | string[] }>;
}>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const path = `/admin/avis/${id}`;
  const session = await requireSession(path);
  const { cree } = await searchParams;

  const review = await getAdminReview(session.token, id);
  if (review === "not_found") {
    notFound();
  }

  // Sans lecture fiable, pas de formulaire : une version perimee ferait
  // echouer (409) le prochain enregistrement.
  if (review === null) {
    return (
      <>
        <h1>Avis</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire l&apos;avis, réessayez.
          </p>
          <a href={path} className={styles.reload}>
            Recharger
          </a>
        </div>
      </>
    );
  }

  return (
    <>
      <p>
        <Link href="/admin/avis">Retour aux avis</Link>
      </p>
      <h1>{`Avis de ${review.content.author}`}</h1>
      <SelectionToggle
        id={review.id}
        version={review.version}
        selected={review.selected}
        role={session.role}
      />
      <ClearFlash params={FLASH_PARAMS} />
      <UnsavedChangesProvider>
        <ReviewForm
          review={{
            id: review.id,
            version: review.version,
            selected: review.selected,
          }}
          role={session.role}
          initial={toReviewValues(review.content)}
          initialMessage={cree === "1" ? REVIEW_SAVED_MESSAGE : undefined}
        />
        <DeleteReview id={review.id} role={session.role} />
      </UnsavedChangesProvider>
    </>
  );
}
