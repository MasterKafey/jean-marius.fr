"use client";

import { startTransition, useActionState, useRef } from "react";
import { useMounted } from "@/lib/useMounted";
import { ActionAlert } from "./ActionAlert";
import { runLifecycle } from "./actions";
import { INITIAL_LIFECYCLE_STATE, type LifecycleState } from "./messages";
import styles from "./ArticleForm.module.css";

/** Action serveur de la decision : recoit `intent` (`approve` ou `reject`) et `version`. */
export type DecisionAction = (
  previous: LifecycleState,
  data: FormData,
) => Promise<LifecycleState>;

/**
 * « Valider la révision » / « Rejeter la révision » (Jean seulement), avec la
 * version que la page a rendue : Jean valide exactement le contenu affiche.
 * Si l'agent a remplace la revision entre-temps, l'API repond 409 et l'alerte
 * propose « Recharger » ; jamais de nouvel essai automatique. En cas de
 * succes, l'action redirige vers le contenu.
 *
 * Par defaut, la decision porte sur l'article `id` (`runLifecycle`). Un autre
 * contenu (une page) passe son action, ses champs caches et son lien de
 * rechargement.
 */
export function RevisionDecision({
  id,
  version,
  action: decide = runLifecycle,
  fields,
  reloadHref,
}: Readonly<{
  id?: string;
  version: number;
  action?: DecisionAction;
  /** Champs caches envoyes avec la decision (par defaut : `id`). */
  fields?: Readonly<Record<string, string>>;
  reloadHref?: string;
}>) {
  const [state, action, pending] = useActionState<LifecycleState, FormData>(
    decide,
    INITIAL_LIFECYCLE_STATE,
  );
  const intent = useRef("");
  const mounted = useMounted();
  const disabled = pending || !mounted;
  const hidden = fields ?? { id: id ?? "" };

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
      {Object.entries(hidden).map(([name, value]) => (
        <input key={name} type="hidden" name={name} value={value} />
      ))}
      <input type="hidden" name="version" value={String(version)} />
      <div className={styles.buttons}>
        {button("approve", "Valider la révision")}
        {button("reject", "Rejeter la révision")}
      </div>
      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={reloadHref ?? `/admin/articles/${id ?? ""}/revision`}
      />
    </form>
  );
}
