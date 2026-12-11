"use client";

import { startTransition, useActionState } from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import type { Role } from "@/features/articles/lifecycle";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import listStyles from "@/app/admin/(protected)/articles/page.module.css";
import { setSelection } from "./actions";
import { INITIAL_SELECTION_STATE, type SelectionState } from "./messages";

export type SelectionToggleProps = {
  id: string;
  /** Version et etat tels que la page les a lus. */
  version: number;
  selected: boolean;
  role: Role;
};

/**
 * Etat d'affichage d'un avis (« Affiché » ou « Masqué », en texte) et son
 * bouton : « Afficher sur le site » pour Jean seul, « Retirer du site » pour
 * les deux roles (l'API tranche de toute facon). L'action est immediate ; la
 * reponse de l'API donne l'etat et la version a jour, sans attendre la page.
 */
export function SelectionToggle({
  id,
  version,
  selected,
  role,
}: Readonly<SelectionToggleProps>) {
  const [state, action, pending] = useActionState<SelectionState, FormData>(
    setSelection,
    INITIAL_SELECTION_STATE,
  );
  const mounted = useMounted();

  // La reponse la plus recente fait foi, sauf si la page a ete relue depuis.
  const fresh =
    state.review !== undefined && state.review.version >= version
      ? state.review
      : { version, selected };
  const intent = fresh.selected ? "unselect" : "select";
  const canAct = fresh.selected || role === "owner";

  return (
    <form
      method="post"
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      aria-label="Affichage de l'avis"
      noValidate
    >
      <input type="hidden" name="id" value={id} />
      <input type="hidden" name="version" value={String(fresh.version)} />
      <input type="hidden" name="intent" value={intent} />
      <span className={listStyles.badges}>
        <span
          className={listStyles.badge}
          data-status={fresh.selected ? "published" : "draft"}
        >
          {fresh.selected ? "Affiché" : "Masqué"}
        </span>
      </span>
      {canAct ? (
        <button
          type="submit"
          className={formStyles.secondary}
          disabled={pending || !mounted}
        >
          {fresh.selected ? "Retirer du site" : "Afficher sur le site"}
        </button>
      ) : null}
      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={`/admin/avis/${id}`}
      />
    </form>
  );
}
