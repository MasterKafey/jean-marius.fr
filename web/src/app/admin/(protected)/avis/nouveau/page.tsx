import { requireSession } from "@/features/auth/requireSession";
import { EMPTY_REVIEW_VALUES } from "@/features/reviews-admin/fields";
import { ReviewForm } from "@/features/reviews-admin/ReviewForm";

export default async function NewReviewPage() {
  const session = await requireSession("/admin/avis/nouveau");

  return (
    <>
      <h1>Nouvel avis</h1>
      <ReviewForm
        review={null}
        role={session.role}
        initial={EMPTY_REVIEW_VALUES}
      />
    </>
  );
}
