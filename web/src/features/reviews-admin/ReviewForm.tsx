"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
  type HTMLInputTypeAttribute,
} from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import type { Role } from "@/features/articles/lifecycle";
import { useUnsavedChanges } from "@/features/articles/unsavedChanges";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import { saveReview } from "./actions";
import {
  REVIEW_LABELS as LABELS,
  REVIEW_SOURCES,
  type ReviewFormValues,
  type ReviewSource,
} from "./fields";
import {
  INITIAL_REVIEW_FORM_STATE,
  type ReviewFormState,
  type ReviewSnapshot,
} from "./messages";

const ADMIN_PATH = "/admin/avis";
export const LINK_HINT =
  "Lien complet vers l'avis sur la plateforme (pas de lien raccourci).";
export const DISPLAYED_HINT =
  "Cet avis est affiché sur le site : seul Jean peut le modifier. Retirez-le du site pour le reprendre.";

function sameValues(a: ReviewFormValues, b: ReviewFormValues): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

type FieldProps = {
  name: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  hint?: string;
  type?: HTMLInputTypeAttribute;
  required?: boolean;
  multiline?: boolean;
  min?: number;
  max?: number;
};

/** Champ de l'avis : libelle, aide, erreur sous le champ (`aria-invalid`, `aria-describedby`). */
function Field({
  name,
  label,
  value,
  onChange,
  error,
  hint,
  type = "text",
  required,
  multiline,
  min,
  max,
}: Readonly<FieldProps>) {
  const describedBy = [hint && `${name}-hint`, error && `${name}-error`]
    .filter(Boolean)
    .join(" ");
  const shared = {
    id: name,
    name,
    value,
    className: formStyles.input,
    required,
    "aria-invalid": error ? true : undefined,
    "aria-describedby": describedBy || undefined,
  };
  return (
    <div className={formStyles.field}>
      <label htmlFor={name} className={formStyles.label}>
        {label}
      </label>
      {hint ? (
        <p id={`${name}-hint`} className={formStyles.hint}>
          {hint}
        </p>
      ) : null}
      {multiline ? (
        <textarea
          {...shared}
          rows={6}
          onChange={(event) => onChange(event.target.value)}
        />
      ) : (
        <input
          {...shared}
          type={type}
          min={min}
          max={max}
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {error ? (
        <p id={`${name}-error`} className={formStyles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

export type ReviewFormProps = {
  /** `null` : nouvel avis. */
  review: { id: string; version: number; selected: boolean } | null;
  role: Role;
  initial: ReviewFormValues;
  /** Message affiche avant toute action (ex. apres une creation). */
  initialMessage?: string;
};

/**
 * Formulaire d'avis, sur le modele du formulaire d'etude de cas : action
 * serveur via `useActionState`, champs controles, bouton desactive avant
 * l'hydratation. Apres un enregistrement, les champs repartent de l'avis
 * renvoye (`key`) ; la version envoyee est la plus recente entre celle de la
 * page (relue apres une selection) et celle du dernier enregistrement.
 */
export function ReviewForm({
  review,
  role,
  initial,
  initialMessage,
}: Readonly<ReviewFormProps>) {
  const [state, action, pending] = useActionState<ReviewFormState, FormData>(
    saveReview,
    INITIAL_REVIEW_FORM_STATE,
  );
  const saved: ReviewSnapshot | undefined = state.review;
  const fromSave =
    saved !== undefined && (review === null || saved.version >= review.version);

  return (
    <ReviewFormBody
      key={fromSave ? saved.version : "initial"}
      id={review?.id ?? null}
      version={
        review === null ? null : Math.max(review.version, saved?.version ?? 0)
      }
      selected={fromSave ? saved.selected : (review?.selected ?? false)}
      initial={fromSave ? saved.values : initial}
      role={role}
      initialMessage={initialMessage}
      state={state}
      action={action}
      pending={pending}
    />
  );
}

function ReviewFormBody({
  id,
  version,
  selected,
  initial,
  role,
  initialMessage,
  state,
  action,
  pending,
}: Readonly<{
  id: string | null;
  version: number | null;
  selected: boolean;
  initial: ReviewFormValues;
  role: Role;
  initialMessage?: string;
  state: ReviewFormState;
  action: (data: FormData) => void;
  pending: boolean;
}>) {
  const [values, setValues] = useState(initial);
  const mounted = useMounted();
  const formRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    formRef.current?.setAttribute("data-hydrated", "true");
  }, []);

  const { setDirty } = useUnsavedChanges();
  const dirty = !sameValues(values, initial);
  useEffect(() => {
    setDirty(dirty);
  }, [dirty, setDirty]);
  useEffect(() => () => setDirty(false), [setDirty]);

  // Apres un refus, le focus va au premier champ signale.
  useEffect(() => {
    if (Object.keys(state.errors).length === 0) {
      return;
    }
    formRef.current
      ?.querySelector<HTMLElement>('[aria-invalid="true"]')
      ?.focus();
  }, [state]);

  const set =
    <K extends keyof ReviewFormValues>(key: K) =>
    (value: ReviewFormValues[K]) =>
      setValues((current) => ({ ...current, [key]: value }));

  const { errors } = state;
  // Message apres redirection (`?cree=1`), annonce apres l'hydratation.
  const shown =
    state === INITIAL_REVIEW_FORM_STATE
      ? { ...state, message: mounted ? (initialMessage ?? null) : null }
      : state;
  const sourceError = errors.source;
  // Avis affiche : tout son contenu est public, l'agent le lit sans le modifier.
  const locked = selected && role === "agent";

  return (
    <form
      ref={formRef}
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      method="post"
      className={formStyles.form}
      noValidate
    >
      <input type="hidden" name="id" value={id ?? ""} />
      <input
        type="hidden"
        name="version"
        value={version === null ? "" : String(version)}
      />

      {locked ? <p className={formStyles.hint}>{DISPLAYED_HINT}</p> : null}

      <fieldset disabled={locked} className={formStyles.group}>
        <Field
          name="text"
          label={LABELS.text}
          value={values.text}
          onChange={set("text")}
          error={errors.text}
          multiline
        />
        <Field
          name="author"
          label={LABELS.author}
          value={values.author}
          onChange={set("author")}
          error={errors.author}
        />
        <Field
          name="authorRole"
          label={LABELS.authorRole}
          value={values.authorRole}
          onChange={set("authorRole")}
          error={errors.authorRole}
        />

        <div className={formStyles.field}>
          <label htmlFor="source" className={formStyles.label}>
            {LABELS.source}
          </label>
          <select
            id="source"
            name="source"
            className={formStyles.input}
            value={values.source}
            onChange={(event) =>
              set("source")(event.target.value as ReviewSource)
            }
            aria-invalid={sourceError ? true : undefined}
            aria-describedby={sourceError ? "source-error" : undefined}
          >
            {REVIEW_SOURCES.map((source) => (
              <option key={source.value} value={source.value}>
                {source.label}
              </option>
            ))}
          </select>
          {sourceError ? (
            <p id="source-error" className={formStyles.error}>
              {sourceError}
            </p>
          ) : null}
        </div>

        <Field
          name="sourceUrl"
          label={LABELS.sourceUrl}
          type="url"
          required
          value={values.sourceUrl}
          onChange={set("sourceUrl")}
          error={errors.sourceUrl}
          hint={LINK_HINT}
        />
        <Field
          name="rating"
          label={LABELS.rating}
          type="number"
          min={1}
          max={5}
          value={values.rating}
          onChange={set("rating")}
          error={errors.rating}
        />
        <Field
          name="receivedOn"
          label={LABELS.receivedOn}
          type="date"
          value={values.receivedOn}
          onChange={set("receivedOn")}
          error={errors.receivedOn}
        />
      </fieldset>

      {locked ? null : (
        <button
          type="submit"
          className={formStyles.button}
          disabled={pending || !mounted}
        >
          Enregistrer
        </button>
      )}

      <ActionAlert
        message={shown.message}
        formError={shown.formError}
        conflict={shown.conflict}
        reloadHref={
          id === null ? `${ADMIN_PATH}/nouveau` : `${ADMIN_PATH}/${id}`
        }
      />
    </form>
  );
}
