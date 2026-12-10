import type { components } from "@/lib/api/schema";
import type { ArticleStatus } from "./statusLabel";

export type Role = components["schemas"]["ActorRole"];

export type LifecycleAction =
  "submit" | "back_to_draft" | "publish" | "unpublish" | "delete";

/**
 * Actions de cycle de vie proposees a l'ecran, dans l'ordre d'affichage.
 * Simple confort : l'API applique les memes regles et refuse le reste (403/422).
 *
 * - Envoyer en relecture : brouillon. Renvoyer en brouillon : en relecture.
 * - Publier : brouillon ou en relecture ; l'agent seulement si Jean l'autorise
 *   (`agentCanPublish`) ; un article depublie ne se republie que par Jean.
 * - Depublier : Jean, article publie. Supprimer : Jean, article pas en ligne.
 */
export function availableActions({
  role,
  status,
  agentCanPublish,
}: Readonly<{
  role: Role;
  status: ArticleStatus;
  agentCanPublish: boolean;
}>): LifecycleAction[] {
  const owner = role === "owner";
  const actions: LifecycleAction[] = [];
  if (status === "draft") {
    actions.push("submit");
  }
  if (status === "in_review") {
    actions.push("back_to_draft");
  }
  const canPublish =
    status === "unpublished"
      ? owner
      : (status === "draft" || status === "in_review") &&
        (owner || agentCanPublish);
  if (canPublish) {
    actions.push("publish");
  }
  if (owner && status === "published") {
    actions.push("unpublish");
  }
  if (owner && status !== "published") {
    actions.push("delete");
  }
  return actions;
}
