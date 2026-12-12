"use client";

import { startTransition, useActionState } from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import listStyles from "@/app/admin/(protected)/articles/page.module.css";
import { changeMessageStatus } from "./actions";
import {
  INITIAL_STATE,
  NOT_SPAM_ACTION,
  STATUSES,
  STATUS_ACTIONS,
  statusLabel,
  type MessageStatus,
  type StatusState,
} from "./labels";

/**
 * Statut d'un message, en texte, et un bouton par autre statut. La reponse de
 * l'API donne le statut a jour sans attendre la page.
 */
export function StatusActions({
  id,
  status,
}: Readonly<{ id: string; status: MessageStatus }>) {
  const [state, action, pending] = useActionState<StatusState, FormData>(
    changeMessageStatus,
    INITIAL_STATE,
  );
  const mounted = useMounted();
  const current = state.status ?? status;
  // Un indesirable n'a qu'une sortie : « Ce n'est pas du spam » (retour en non lu).
  const targets: readonly MessageStatus[] =
    current === "indesirable"
      ? ["non_lu"]
      : STATUSES.filter((target) => target !== current);

  return (
    <div>
      <p>
        Statut :{" "}
        <span
          className={listStyles.badge}
          data-status={current === "non_lu" ? "draft" : "published"}
        >
          {statusLabel(current)}
        </span>
      </p>
      <div className={formStyles.buttons}>
        {targets.map((target) => (
          <form
            key={target}
            method="post"
            onSubmit={(event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              startTransition(() => action(data));
            }}
            noValidate
          >
            <input type="hidden" name="id" value={id} />
            <input type="hidden" name="status" value={target} />
            <button
              type="submit"
              className={formStyles.secondary}
              disabled={pending || !mounted}
            >
              {current === "indesirable"
                ? NOT_SPAM_ACTION
                : STATUS_ACTIONS[target]}
            </button>
          </form>
        ))}
      </div>
      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={`/admin/messages/${id}`}
      />
    </div>
  );
}
