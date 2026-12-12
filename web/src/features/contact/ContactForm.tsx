"use client";

import { useActionState, useEffect, useRef } from "react";
import { submitContact } from "./actions";
import {
  CONTACT_DATA_NOTICE,
  CONTACT_FORM_DOWN_NOTE,
  CONTACT_LABELS as LABELS,
  CONTACT_MAX_LENGTHS as MAX,
  CONTACT_SENT_MESSAGE,
  INITIAL_CONTACT_STATE,
  type ContactField,
  type ContactState,
} from "./messages";
import styles from "./ContactForm.module.css";

const AUTOCOMPLETE: Record<ContactField, string> = {
  name: "name",
  email: "email",
  subject: "off",
  message: "off",
};

/** Champ visible : libelle, erreur sous le champ (`aria-invalid`, `aria-describedby`). */
function Field({
  name,
  state,
}: Readonly<{ name: ContactField; state: ContactState }>) {
  const error = state.errors[name];
  const shared = {
    id: `contact-${name}`,
    name,
    // Saisie rendue apres un echec, y compris sans JavaScript.
    defaultValue: state.values[name],
    maxLength: MAX[name],
    autoComplete: AUTOCOMPLETE[name],
    required: true,
    className: styles.input,
    "aria-invalid": error ? true : undefined,
    "aria-describedby": error ? `contact-${name}-error` : undefined,
  };
  return (
    <div className={styles.field}>
      <label htmlFor={`contact-${name}`} className={styles.label}>
        {LABELS[name]}
      </label>
      {name === "message" ? (
        <textarea {...shared} rows={8} />
      ) : (
        <input {...shared} type={name === "email" ? "email" : "text"} />
      )}
      {error ? (
        <p id={`contact-${name}-error`} className={styles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

/**
 * Formulaire de contact public. Action serveur liee au `form` : sans
 * JavaScript (ou avant l'hydratation), l'envoi natif passe par la meme action
 * et la page revient avec la confirmation ou l'erreur. Le bouton n'est
 * desactive que pendant l'envoi (double clic) ou sans jeton de formulaire.
 * Apres un succes, la confirmation remplace le formulaire et prend le focus.
 */
export function ContactForm({
  token: renderedToken,
}: Readonly<{ token: string | null }>) {
  const [state, action, pending] = useActionState(
    submitContact,
    INITIAL_CONTACT_STATE,
  );
  const formRef = useRef<HTMLFormElement>(null);
  const statusRef = useRef<HTMLParagraphElement>(null);
  // Jeton renouvele par l'action (l'ancien avait expire), sinon celui du rendu.
  const token = state.token !== undefined ? state.token : renderedToken;
  const unavailable = token === null;

  useEffect(() => {
    formRef.current?.setAttribute("data-hydrated", "true");
  }, []);

  useEffect(() => {
    if (state.status === "sent") {
      statusRef.current?.focus();
      return;
    }
    // Apres un refus, le focus va au premier champ signale.
    formRef.current
      ?.querySelector<HTMLElement>('[aria-invalid="true"]')
      ?.focus();
  }, [state]);

  return (
    <div className={styles.contact}>
      {state.status === "sent" ? (
        <p ref={statusRef} role="status" tabIndex={-1} className={styles.sent}>
          {CONTACT_SENT_MESSAGE}
        </p>
      ) : (
        // `method="post"` et `encType` : poses par React pour une action serveur.
        <form ref={formRef} action={action} className={styles.form}>
          {unavailable ? (
            <p className={styles.note}>{CONTACT_FORM_DOWN_NOTE}</p>
          ) : null}
          <input type="hidden" name="token" value={token ?? ""} />
          <fieldset disabled={unavailable} className={styles.fields}>
            <Field name="name" state={state} />
            <Field name="email" state={state} />
            <Field name="subject" state={state} />
            <Field name="message" state={state} />
            {/* Champ piege : hors ecran (pas `display: none`, que certains robots
                sautent), cache aux lecteurs d'ecran et hors du parcours clavier. */}
            <div className={styles.trap} aria-hidden="true">
              <label htmlFor="contact-website">Site web (laissez vide)</label>
              <input
                id="contact-website"
                name="website"
                type="text"
                tabIndex={-1}
                autoComplete="off"
                defaultValue=""
              />
            </div>
          </fieldset>
          <button
            type="submit"
            className={styles.button}
            disabled={pending || unavailable}
          >
            Envoyer
          </button>
          {state.formError ? (
            <p role="alert" className={styles.alert}>
              {state.formError}
            </p>
          ) : null}
        </form>
      )}
      <p className={styles.notice}>{CONTACT_DATA_NOTICE}</p>
    </div>
  );
}
