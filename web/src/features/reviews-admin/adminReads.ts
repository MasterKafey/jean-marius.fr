import "server-only";
import { read } from "@/features/articles/adminReads";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

type ReviewView = components["schemas"]["ReviewView"];

/** Avis de l'admin ; `null` si la lecture echoue. */
export async function listAdminReviews(
  token: string,
): Promise<ReviewView[] | null> {
  const result = await read("listAdminReviews", (init) =>
    adminApi(token).GET("/api/admin/reviews", init),
  );
  return result !== null && "data" in result ? result.data : null;
}

/** Un avis (l'API n'a que la liste) ; `"not_found"` s'il n'existe pas. */
export async function getAdminReview(
  token: string,
  id: string,
): Promise<ReviewView | "not_found" | null> {
  const reviews = await listAdminReviews(token);
  if (reviews === null) {
    return null;
  }
  return reviews.find((review) => review.id === id) ?? "not_found";
}
