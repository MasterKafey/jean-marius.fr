"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
} from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import type { Role } from "@/features/articles/lifecycle";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import { deleteReview } from "./actions";
import { INITIAL_DELETE_STATE, type DeleteState } from "./messages";

/**
 * « Supprimer » (Jean seul), avec confirmation dans la page : pas de
 * `window.confirm`, qui bloque un agent pilotant le navigateur.
 */
export function DeleteReview({
  id,
  role,
}: Readonly<{ id: string; role: Role }>) {
  const [state, action, pending] = useActionState<DeleteState, FormData>(
    deleteReview,
    INITIAL_DELETE_STATE,
  );
  const [confirming, setConfirming] = useState(false);
  const confirmRef = useRef<HTMLButtonElement>(null);
  const mounted = useMounted();

  useEffect(() => {
    if (confirming) {
      confirmRef.current?.focus();
    }
  }, [confirming]);

  if (role !== "owner") {
    return null;
  }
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
      aria-label="Suppression de l'avis"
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
        reloadHref={`/admin/avis/${id}`}
      />
    </form>
  );
}
