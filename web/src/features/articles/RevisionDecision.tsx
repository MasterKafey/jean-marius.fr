"use client";

import { startTransition, useActionState, useRef } from "react";
import { useMounted } from "@/lib/useMounted";
import { ActionAlert } from "./ActionAlert";
import { runLifecycle } from "./actions";
import { INITIAL_LIFECYCLE_STATE, type LifecycleState } from "./messages";
import styles from "./ArticleForm.module.css";

/**
 * « Valider la révision » / « Rejeter la révision » (Jean seulement), avec la
 * version que la page a rendue : Jean valide exactement le contenu affiche.
 * Si l'agent a remplace la revision entre-temps, l'API repond 409 et l'alerte
 * propose « Recharger » ; jamais de nouvel essai automatique. En cas de
 * succes, l'action redirige vers l'article.
 */
export function RevisionDecision({
  id,
  version,
}: Readonly<{ id: string; version: number }>) {
  const [state, action, pending] = useActionState<LifecycleState, FormData>(
    runLifecycle,
    INITIAL_LIFECYCLE_STATE,
  );
  const intent = useRef("");
  const mounted = useMounted();
  const disabled = pending || !mounted;

  const button = (value: "approve" | "reject", label: string) => (
    <button
      type="submit"
      name="intent"
      value={value}
      className={value === "approve" ? styles.button : styles.secondary}
      disabled={disabled}
      onClick={() => {
        intent.current = value;
      }}
    >
      {label}
    </button>
  );

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const submitter = (event.nativeEvent as SubmitEvent).submitter;
        data.set(
          "intent",
          submitter instanceof HTMLButtonElement && submitter.value !== ""
            ? submitter.value
            : intent.current,
        );
        startTransition(() => action(data));
      }}
      method="post"
      className={styles.actions}
      aria-label="Décision sur la révision"
      noValidate
    >
      <input type="hidden" name="id" value={id} />
      <input type="hidden" name="version" value={String(version)} />
      <div className={styles.buttons}>
        {button("approve", "Valider la révision")}
        {button("reject", "Rejeter la révision")}
      </div>
      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={`/admin/articles/${id}/revision`}
      />
    </form>
  );
}
