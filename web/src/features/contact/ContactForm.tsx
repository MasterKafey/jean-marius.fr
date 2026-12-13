"use client";

import { useActionState, useEffect, useRef, useState } from "react";
import { submitContact } from "./actions";
import {
  ALTCHA_STRINGS,
  CONTACT_DATA_NOTICE,
  CONTACT_FORM_DOWN_NOTE,
  CONTACT_LABELS as LABELS,
  CONTACT_MAX_LENGTHS as MAX,
  CONTACT_SENT_MESSAGE,
  INITIAL_CONTACT_STATE,
  type ContactField,
  type ContactState,
} from "./messages";
import s from "@/features/pages/blocks/section.module.css";
import p from "@/features/site/page.module.css";
import styles from "./ContactForm.module.css";

const AUTOCOMPLETE: Record<ContactField, string> = {
  name: "name",
  email: "email",
  subject: "off",
  message: "off",
};

const ALTCHA_STRINGS_JSON = JSON.stringify(ALTCHA_STRINGS);

/** Methodes du widget ALTCHA : oublier la preuve, en resoudre une nouvelle. */
type AltchaElement = HTMLElement & {
  reset?: () => unknown;
  verify?: () => unknown;
};

/** Detail de l'evenement `statechange` du widget. */
type AltchaStateDetail = { state?: string; payload?: string | null };

/**
 * Charge le widget ALTCHA (paquet npm, servi par le site) apres l'hydratation
 * seulement : ni le rendu serveur ni l'envoi sans JavaScript n'en dependent,
 * et il reste hors du JavaScript initial de la page. Un echec de chargement
 * est silencieux : le message partira sans preuve, donc en quarantaine.
 */
function useAltchaLoaded(): boolean {
  const [loaded, setLoaded] = useState(false);
  useEffect(() => {
    let active = true;
    import("altcha").then(
      () => {
        if (active) setLoaded(true);
      },
      () => {},
    );
    return () => {
      active = false;
    };
  }, []);
  return loaded;
}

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
 *
 * Avec JavaScript, un widget ALTCHA invisible, rendu hors du formulaire,
 * resout une preuve de travail des le chargement ; la preuve part dans le
 * champ cache `altcha`. Il ne bloque jamais l'envoi : sans preuve prete
 * (resolution en cours, echec, 503, 429, pas de `crypto.subtle`, widget non
 * charge), le message part sans, et l'API le met en quarantaine.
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
  const altchaRef = useRef<AltchaElement>(null);
  const altchaLoaded = useAltchaLoaded();
  // Preuve ALTCHA resolue ; vide tant qu'aucune n'est prete.
  const [proof, setProof] = useState("");
  // Jeton renouvele par l'action (l'ancien avait expire), sinon celui du rendu.
  const token = state.token !== undefined ? state.token : renderedToken;
  const unavailable = token === null;

  useEffect(() => {
    formRef.current?.setAttribute("data-hydrated", "true");
  }, []);

  // Le widget vit hors du `form` : sa case `required` n'entre pas dans la
  // validation native et il ne pose aucun ecouteur `submit`, donc rien ne
  // bloque l'envoi, quel que soit son etat. On recopie la preuve resolue dans
  // le champ cache `altcha` du formulaire, et on l'efface des que le widget
  // n'est plus verifie (expiration, nouvelle resolution, echec).
  useEffect(() => {
    const widget = altchaRef.current;
    if (!altchaLoaded || widget === null) {
      return;
    }
    const onStateChange = (event: Event) => {
      const detail = (event as CustomEvent<AltchaStateDetail>).detail;
      setProof(
        detail.state === "verified" && detail.payload ? detail.payload : "",
      );
    };
    widget.addEventListener("statechange", onStateChange);
    return () => widget.removeEventListener("statechange", onStateChange);
  }, [altchaLoaded]);

  // Une preuve ne sert qu'une fois. Apres chaque envoi, React reinitialise le
  // formulaire : on oublie alors la preuve et le widget en resout une nouvelle.
  useEffect(() => {
    const form = formRef.current;
    if (!altchaLoaded || form === null) {
      return;
    }
    const solveAgain = () => {
      setProof("");
      altchaRef.current?.reset?.();
      altchaRef.current?.verify?.();
    };
    form.addEventListener("reset", solveAgain);
    return () => form.removeEventListener("reset", solveAgain);
  }, [altchaLoaded]);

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
          {proof ? <input type="hidden" name="altcha" value={proof} /> : null}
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
            className={`${s.button} ${p.buttonReset} ${styles.button}`}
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
      {altchaLoaded && state.status !== "sent" ? (
        // Invisible (`hidden`) et hors du `form` : resolution au chargement,
        // sans case a cocher ni validation native. Aucun service ALTCHA
        // heberge : le defi vient du site.
        <div hidden>
          <altcha-widget
            ref={altchaRef}
            challengeurl="/contact/challenge"
            auto="onload"
            workers={2}
            hidefooter
            hidelogo
            strings={ALTCHA_STRINGS_JSON}
          />
        </div>
      ) : null}
      <p className={styles.notice}>{CONTACT_DATA_NOTICE}</p>
    </div>
  );
}
