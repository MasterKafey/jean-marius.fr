"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import {
  actionState,
  call,
  failureState,
  text,
} from "@/features/admin/serverActions";
import { GENERIC_ERROR } from "@/features/articles/messages";
import { sessionForAction } from "@/features/auth/requireSession";
import { adminApi } from "@/lib/api/client";
import { UUID } from "@/lib/uuid";
import {
  MESSAGE_NOT_FOUND_MESSAGE,
  STATUSES,
  statusLabel,
  type DeleteState,
  type MessageStatus,
  type StatusState,
} from "./labels";

const LIST_PATH = "/admin/messages";

/** Aucun champ de formulaire : toute violation va dans l'alerte. */
function isNever(field: string): field is never {
  return field === "";
}

function itemPath(id: string): string {
  return UUID.test(id) ? `${LIST_PATH}/${id}` : LIST_PATH;
}

function isStatus(value: string): value is MessageStatus {
  return (STATUSES as readonly string[]).includes(value);
}

/**
 * Change le statut d'un message (Jean seul : l'agent recoit 403). Renvoie le
 * statut de l'API ; le layout est revalide pour mettre le badge a jour.
 */
export async function changeMessageStatus(
  _prev: StatusState,
  data: FormData,
): Promise<StatusState> {
  const id = text(data, "id");
  const status = text(data, "status");
  const path = itemPath(id);
  const session = await sessionForAction(path);
  if (session === null || !UUID.test(id) || !isStatus(status)) {
    return actionState({ formError: GENERIC_ERROR });
  }

  const result = await call("changeMessageStatus", () =>
    adminApi(session.token).POST("/api/admin/contact-messages/{id}/status", {
      params: { path: { id } },
      body: { status },
    }),
  );
  if (result === null) {
    return actionState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok || result.data === undefined) {
    return failureState(result, {
      context: "changeMessageStatus",
      path,
      notFound: MESSAGE_NOT_FOUND_MESSAGE,
      isField: isNever,
    });
  }
  revalidatePath("/admin", "layout");
  return {
    ...actionState<never>({
      message: `Statut mis à jour : ${statusLabel(result.data.status)}.`,
    }),
    status: result.data.status,
  };
}

/** Supprime un message (Jean seul : l'agent recoit 403), puis revient a la liste. */
export async function deleteMessage(
  _prev: DeleteState,
  data: FormData,
): Promise<DeleteState> {
  const id = text(data, "id");
  const path = itemPath(id);
  const session = await sessionForAction(path);
  if (session === null || !UUID.test(id)) {
    return actionState({ formError: GENERIC_ERROR });
  }

  const result = await call("deleteMessage", () =>
    adminApi(session.token).DELETE("/api/admin/contact-messages/{id}", {
      params: { path: { id } },
    }),
  );
  if (result === null) {
    return actionState({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok) {
    return failureState(result, {
      context: "deleteMessage",
      path,
      notFound: MESSAGE_NOT_FOUND_MESSAGE,
      isField: isNever,
    });
  }
  revalidatePath("/admin", "layout");
  redirect(`${LIST_PATH}?supprime=1`);
}
