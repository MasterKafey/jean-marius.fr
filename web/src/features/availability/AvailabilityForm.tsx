"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";
import { saveAvailability, type FormState } from "./actions";
import styles from "./AvailabilityForm.module.css";

type Status = "available" | "available_from" | "on_mission";

export type AvailabilityFormValues = {
  status: Status;
  availableFrom: string;
  message: string;
};

const MAX_MESSAGE = 140;

const OPTIONS: { value: Status; label: string }[] = [
  { value: "available", label: "Disponible" },
  { value: "available_from", label: "Disponible à partir du" },
  { value: "on_mission", label: "En mission" },
];

const noopSubscribe = () => () => {};

/** `false` au rendu serveur et a l'hydratation, `true` une fois le client monte. */
function useMounted(): boolean {
  return useSyncExternalStore(
    noopSubscribe,
    () => true,
    () => false,
  );
}

const INITIAL_STATE: FormState = { ok: false, errors: {} };

export function AvailabilityForm({
  initial,
  minDate,
}: Readonly<{ initial: AvailabilityFormValues; minDate: string }>) {
  const [state, action, pending] = useActionState(
    saveAvailability,
    INITIAL_STATE,
  );
  // Champs controles : React 19 reinitialise les champs non controles apres
  // l'action, ce qui effacerait la saisie en cas d'erreur.
  const [status, setStatus] = useState<Status>(initial.status);
  const [availableFrom, setAvailableFrom] = useState(initial.availableFrom);
  const [message, setMessage] = useState(initial.message);

  // Signal d'hydratation deterministe pour les tests e2e : avant lui, un envoi
  // natif retomberait sur un GET.
  const mounted = useMounted();
  const formRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    formRef.current?.setAttribute("data-hydrated", "true");
  }, []);

  const { errors } = state;
  const overLimit = message.length > MAX_MESSAGE;
  const messageDescribedBy = [
    "message-count",
    errors.message && "message-error",
  ]
    .filter(Boolean)
    .join(" ");

  return (
    // Pas de prop `action` : React 19 reinitialiserait le formulaire apres
    // l'action (les radios controles retomberaient sur leur valeur initiale).
    <form
      ref={formRef}
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      // Jamais de GET natif : un envoi avant hydratation ne mettrait aucun
      // champ dans l'URL (le bouton est de toute facon desactive jusque-la).
      method="post"
      className={styles.form}
      noValidate
    >
      {/* Groupe de radios explicite : `aria-invalid` est pris en charge par
          le role radiogroup, pas par le role radio. */}
      <fieldset
        role="radiogroup"
        className={styles.fieldset}
        aria-invalid={errors.status ? true : undefined}
        aria-describedby={errors.status ? "status-error" : undefined}
      >
        <legend className={styles.legend}>Statut</legend>
        {OPTIONS.map((option) => (
          <label key={option.value} className={styles.radio}>
            <input
              type="radio"
              name="status"
              value={option.value}
              checked={status === option.value}
              onChange={() => setStatus(option.value)}
              aria-describedby={errors.status ? "status-error" : undefined}
            />
            {option.label}
          </label>
        ))}
        {errors.status ? (
          <p id="status-error" className={styles.error}>
            {errors.status}
          </p>
        ) : null}
      </fieldset>

      {status === "available_from" ? (
        <div className={styles.field}>
          <label htmlFor="availableFrom" className={styles.label}>
            Date de disponibilité
          </label>
          <input
            id="availableFrom"
            name="availableFrom"
            type="date"
            className={styles.input}
            min={minDate}
            value={availableFrom}
            onChange={(event) => setAvailableFrom(event.target.value)}
            aria-invalid={errors.availableFrom ? true : undefined}
            aria-describedby={
              errors.availableFrom ? "availableFrom-error" : undefined
            }
          />
          {errors.availableFrom ? (
            <p id="availableFrom-error" className={styles.error}>
              {errors.availableFrom}
            </p>
          ) : null}
        </div>
      ) : null}

      <div className={styles.field}>
        <label htmlFor="message" className={styles.label}>
          Message (optionnel)
        </label>
        <textarea
          id="message"
          name="message"
          rows={3}
          className={styles.input}
          value={message}
          onChange={(event) => setMessage(event.target.value)}
          aria-invalid={overLimit || errors.message ? true : undefined}
          aria-describedby={messageDescribedBy}
        />
        <p
          id="message-count"
          className={styles.counter}
          aria-live="polite"
          data-state={overLimit ? "error" : "ok"}
        >
          {message.length}/{MAX_MESSAGE}
        </p>
        {errors.message ? (
          <p id="message-error" className={styles.error}>
            {errors.message}
          </p>
        ) : null}
      </div>

      <button
        type="submit"
        className={styles.button}
        disabled={pending || !mounted}
      >
        Enregistrer
      </button>

      {/* Vide pendant l'enregistrement : le message suivant est une nouvelle
          insertion, annoncee meme s'il est identique au precedent. */}
      <p role="status" className={styles.success}>
        {state.ok && !pending ? "Disponibilité enregistrée." : null}
      </p>
      {state.formError ? (
        <p role="alert" className={styles.error}>
          {state.formError}
        </p>
      ) : null}
    </form>
  );
}
