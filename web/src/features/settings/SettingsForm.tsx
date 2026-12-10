"use client";

import { startTransition, useActionState, useState } from "react";
import { useMounted } from "@/lib/useMounted";
import { saveSettings, type SettingsState } from "./actions";
import styles from "@/features/articles/ArticleForm.module.css";

const INITIAL_STATE: SettingsState = { ok: false, formError: null };

/** Case « L'agent peut publier directement », sur le modele d'`AvailabilityForm`. */
export function SettingsForm({
  agentCanPublish,
}: Readonly<{ agentCanPublish: boolean }>) {
  const [state, action, pending] = useActionState(saveSettings, INITIAL_STATE);
  // Case controlee : React 19 reinitialiserait un champ non controle apres l'action.
  const [checked, setChecked] = useState(agentCanPublish);
  const mounted = useMounted();
  // Resultat deja depasse par un nouveau changement de la case : « Réglage
  // enregistré. » ne doit plus s'afficher tant qu'on n'a pas re-enregistre.
  const [staleState, setStaleState] = useState<SettingsState | null>(null);
  const saved = state.ok && staleState !== state;

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      method="post"
      className={styles.form}
      noValidate
    >
      <div className={styles.field}>
        <label className={styles.checkbox}>
          <input
            type="checkbox"
            name="agentCanPublish"
            checked={checked}
            onChange={(event) => {
              setChecked(event.target.checked);
              setStaleState(state);
            }}
            aria-describedby="agentCanPublish-hint"
          />
          L&apos;agent peut publier directement
        </label>
        <p id="agentCanPublish-hint" className={styles.hint}>
          Les articles déjà en ligne restent soumis à votre validation :
          l&apos;agent ne peut que proposer des révisions.
        </p>
      </div>

      <button
        type="submit"
        className={styles.button}
        disabled={pending || !mounted}
      >
        Enregistrer
      </button>

      <p role="status" aria-live="polite" className={styles.success}>
        {saved ? "Réglage enregistré." : null}
      </p>
      {state.formError ? (
        <p role="alert" className={styles.alert}>
          <span className={styles.alertText}>{state.formError}</span>
        </p>
      ) : null}
    </form>
  );
}
