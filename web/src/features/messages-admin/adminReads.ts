import "server-only";
import { read } from "@/features/articles/adminReads";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

type MessageView = components["schemas"]["ContactMessageView"];

/** Messages de Jean, non lus d'abord ; `"forbidden"` pour l'agent, `null` si la lecture echoue. */
export async function listContactMessages(
  token: string,
  statut?: "indesirable",
): Promise<MessageView[] | "forbidden" | null> {
  const result = await read("listContactMessages", (init) =>
    adminApi(token).GET("/api/admin/contact-messages", {
      ...init,
      params: { query: statut === undefined ? {} : { statut } },
    }),
  );
  if (result === null) {
    return null;
  }
  if ("data" in result) {
    return result.data;
  }
  return result.status === 403 ? "forbidden" : null;
}

/** Un message ; `"not_found"` s'il a ete supprime ou purge. */
export async function getContactMessage(
  token: string,
  id: string,
): Promise<MessageView | "not_found" | "forbidden" | null> {
  const result = await read("getContactMessage", (init) =>
    adminApi(token).GET("/api/admin/contact-messages/{id}", {
      ...init,
      params: { path: { id } },
    }),
  );
  if (result === null) {
    return null;
  }
  if ("data" in result) {
    return result.data;
  }
  if (result.status === 404) {
    return "not_found";
  }
  return result.status === 403 ? "forbidden" : null;
}

/** Nombre de non lus ; `null` si illisible (la navigation s'affiche alors sans badge). */
export async function countUnreadMessages(
  token: string,
): Promise<number | null> {
  const result = await read("countUnreadMessages", (init) =>
    adminApi(token).GET("/api/admin/contact-messages/unread-count", init),
  );
  return result !== null && "data" in result ? result.data.count : null;
}
