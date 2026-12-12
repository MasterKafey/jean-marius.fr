"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
} from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import { deleteMessage } from "./actions";
import { INITIAL_STATE, type DeleteState } from "./labels";

/**
 * « Supprimer », avec confirmation dans la page : pas de `window.confirm`,
 * qui bloque un agent pilotant le navigateur. Rien ne part avant la
 * confirmation.
 */
export function DeleteMessage({ id }: Readonly<{ id: string }>) {
  const [state, action, pending] = useActionState<DeleteState, FormData>(
    deleteMessage,
    INITIAL_STATE,
  );
  const [confirming, setConfirming] = useState(false);
  const confirmRef = useRef<HTMLButtonElement>(null);
  const openRef = useRef<HTMLButtonElement>(null);
  const wasConfirming = useRef(false);
  const mounted = useMounted();

  // Ouverture : focus sur « Confirmer » ; fermeture : retour sur « Supprimer »
  // (le bouton avait ete demonte, le focus serait perdu).
  useEffect(() => {
    if (confirming) {
      confirmRef.current?.focus();
    } else if (wasConfirming.current) {
      openRef.current?.focus();
    }
    wasConfirming.current = confirming;
  }, [confirming]);

  const disabled = pending || !mounted;

  return (
    <form
      method="post"
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      className={formStyles.actions}
      aria-label="Suppression du message"
      noValidate
    >
      <input type="hidden" name="id" value={id} />
      {confirming ? (
        <div className={formStyles.confirm}>
          <p className={formStyles.alertText}>La suppression est définitive.</p>
          <div className={formStyles.buttons}>
            <button
              ref={confirmRef}
              type="submit"
              className={formStyles.danger}
              disabled={disabled}
            >
              Confirmer la suppression
            </button>
            <button
              type="button"
              className={formStyles.secondary}
              onClick={() => setConfirming(false)}
            >
              Annuler
            </button>
          </div>
        </div>
      ) : (
        <div className={formStyles.buttons}>
          <button
            ref={openRef}
            type="button"
            className={formStyles.danger}
            disabled={disabled}
            onClick={() => setConfirming(true)}
          >
            Supprimer
          </button>
        </div>
      )}
      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={`/admin/messages/${id}`}
      />
    </form>
  );
}
