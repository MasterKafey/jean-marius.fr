"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
} from "react";
import { useMounted } from "@/lib/useMounted";
import { ActionAlert } from "./ActionAlert";
import { runLifecycle } from "./actions";
import { availableActions, type LifecycleAction, type Role } from "./lifecycle";
import {
  INITIAL_LIFECYCLE_STATE,
  UNSAVED_CHANGES_MESSAGE,
  type LifecycleState,
} from "./messages";
import type { ArticleStatus } from "./statusLabel";
import { useUnsavedChanges } from "./unsavedChanges";
import styles from "./ArticleForm.module.css";

/** Contenu publiable : un article ou une etude de cas (memes etats, memes regles). */
export type PublicationResource = "articles" | "case-studies";

/** Ce qui change d'un contenu a l'autre : l'adresse de sa page et son nom dans les textes. */
const RESOURCES: Record<
  PublicationResource,
  { adminPath: string; scheduled: string }
> = {
  articles: { adminPath: "/admin/articles", scheduled: "l'article" },
  "case-studies": {
    adminPath: "/admin/realisations",
    scheduled: "l'étude de cas",
  },
};

export type PublicationActionsProps = {
  /** Contenu vise : envoye a l'action (routes de l'API), choisit aussi les textes. */
  resource: PublicationResource;
  id: string;
  /**
   * Version du contenu tel que la page l'affiche (meme lecture que le statut
   * et le contenu en ligne montres), envoyee avec chaque action : l'action
   * porte exactement sur cet etat. Elle vient des props de la page, jamais de
   * la saisie du formulaire ; apres toute action ou tout enregistrement, la
   * page est relue et ces props arrivent ensemble.
   */
  version: number;
  status: ArticleStatus;
  role: Role;
  agentCanPublish: boolean;
  /** Date de publication actuelle, en `datetime-local` heure de Paris (vide si aucune). */
  publishedAt: string;
};

const LABELS: Record<Exclude<LifecycleAction, "delete">, string> = {
  submit: "Envoyer en relecture",
  back_to_draft: "Renvoyer en brouillon",
  publish: "Publier",
  unpublish: "Dépublier",
};

/**
 * Actions de cycle de vie d'un article ou d'une etude de cas, permises par le
 * role et le statut (l'API tranche de toute facon). « Supprimer » demande une
 * confirmation dans la page, sans `window.confirm` : un agent qui pilote
 * Chrome bute sur les boites de dialogue.
 */
export function PublicationActions({
  resource,
  id,
  version,
  status,
  role,
  agentCanPublish,
  publishedAt,
}: Readonly<PublicationActionsProps>) {
  const { adminPath, scheduled } = RESOURCES[resource];
  const [state, action, pending] = useActionState<LifecycleState, FormData>(
    runLifecycle,
    INITIAL_LIFECYCLE_STATE,
  );
  const [date, setDate] = useState(publishedAt);
  const [confirming, setConfirming] = useState(false);
  const intent = useRef<string>("");
  const confirmRef = useRef<HTMLButtonElement>(null);
  const mounted = useMounted();
  const { dirty } = useUnsavedChanges();

  // Apres un refus de la date, le focus va au champ.
  useEffect(() => {
    if (state.errors.publishedAt) {
      document.getElementById("publishedAt")?.focus();
    }
  }, [state]);

  useEffect(() => {
    if (confirming) {
      confirmRef.current?.focus();
    }
  }, [confirming]);

  const actions = availableActions({ role, status, agentCanPublish });
  // Rien a proposer et rien a dire : aucun rendu. Apres une action qui ne
  // laisse plus rien a faire (l'agent vient de publier), le formulaire reste,
  // sans bouton, pour garder sa region de statut et le resultat annonce.
  if (actions.length === 0 && state === INITIAL_LIFECYCLE_STATE) {
    return null;
  }

  const disabled = pending || !mounted;
  const dateError = state.errors.publishedAt;
  const dateDescribedBy = ["publishedAt-hint", dateError && "publishedAt-error"]
    .filter(Boolean)
    .join(" ");

  const submitButton = (value: LifecycleAction, label: string) => (
    <button
      key={value}
      type="submit"
      name="intent"
      value={value}
      className={value === "publish" ? styles.button : styles.secondary}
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
        // Le bouton qui a envoye le formulaire fait foi ; a defaut, le dernier clique.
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
      aria-label="Cycle de vie"
      noValidate
    >
      <input type="hidden" name="resource" value={resource} />
      <input type="hidden" name="id" value={id} />
      <input type="hidden" name="version" value={String(version)} />

      {actions.includes("publish") ? (
        <div className={styles.field}>
          <label htmlFor="publishedAt" className={styles.label}>
            Date de publication
          </label>
          <p id="publishedAt-hint" className={styles.hint}>
            Heure de Paris. Vide : maintenant. Une date future programme{" "}
            {scheduled}.
          </p>
          <input
            id="publishedAt"
            name="publishedAt"
            type="datetime-local"
            className={styles.input}
            value={date}
            onChange={(event) => setDate(event.target.value)}
            // Entree ne doit pas declencher le premier bouton (« Envoyer en
            // relecture ») par envoi implicite : seul un clic choisit l'action.
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
              }
            }}
            aria-invalid={dateError ? true : undefined}
            aria-describedby={dateDescribedBy}
          />
          {dateError ? (
            <p id="publishedAt-error" className={styles.error}>
              {dateError}
            </p>
          ) : null}
        </div>
      ) : null}

      <p aria-live="polite" className={styles.hint}>
        {dirty ? UNSAVED_CHANGES_MESSAGE : null}
      </p>

      <div className={styles.buttons}>
        {actions.map((value) =>
          value === "delete" ? null : submitButton(value, LABELS[value]),
        )}
        {actions.includes("delete") && !confirming ? (
          <button
            type="button"
            className={styles.danger}
            disabled={disabled}
            onClick={() => setConfirming(true)}
          >
            Supprimer
          </button>
        ) : null}
      </div>

      {confirming ? (
        <div className={styles.confirm}>
          <p className={styles.alertText}>La suppression est définitive.</p>
          <div className={styles.buttons}>
            <button
              ref={confirmRef}
              type="submit"
              name="intent"
              value="delete"
              className={styles.danger}
              disabled={disabled}
              onClick={() => {
                intent.current = "delete";
              }}
            >
              Confirmer la suppression
            </button>
            <button
              type="button"
              className={styles.secondary}
              onClick={() => setConfirming(false)}
            >
              Annuler
            </button>
          </div>
        </div>
      ) : null}

      <ActionAlert
        message={state.message}
        formError={state.formError}
        conflict={state.conflict}
        reloadHref={`${adminPath}/${id}`}
      />
    </form>
  );
}
