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
import { saveArticle } from "./actions";
import { CoverField, type Cover } from "./CoverField";
import type { Role } from "./lifecycle";
import { MarkdownField } from "./MarkdownField";
import type { ArticleFormValues } from "./formValues";
import {
  ARTICLE_FIELDS,
  INITIAL_FORM_STATE,
  type ArticleField,
  type ArticleFormState,
  type ArticleSnapshot,
} from "./messages";
import type { ArticleStatus } from "./statusLabel";
import { useUnsavedChanges } from "./unsavedChanges";
import styles from "./ArticleForm.module.css";

export type { ArticleFormValues };

/** Identifiant du champ a focaliser pour chaque erreur (la couverture : le champ fichier). */
const FIELD_IDS: Record<ArticleField, string> = {
  title: "title",
  seoTitle: "seoTitle",
  slug: "slug",
  description: "description",
  categoryId: "categoryId",
  coverMediaId: "cover",
  coverAlt: "coverAlt",
  body: "body",
};

function sameValues(a: ArticleFormValues, b: ArticleFormValues): boolean {
  return (Object.keys(a) as (keyof ArticleFormValues)[]).every(
    (key) => a[key] === b[key],
  );
}

export type ArticleFormProps = {
  /** `null` : nouvel article. */
  article: { id: string; version: number; status: ArticleStatus } | null;
  role: Role;
  categories: readonly { id: string; name: string }[];
  initial: ArticleFormValues;
  /** Message affiche avant toute action (ex. apres une creation). */
  initialMessage?: string;
  /** Une revision attend : Jean l'approuve ou la refuse avant d'en proposer une. */
  pendingRevision?: boolean;
};

export type TextFieldProps = {
  /** Nom envoye et `id` du champ (un champ du formulaire d'article ou d'etude de cas). */
  name: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  max?: number;
  hint?: string;
  multiline?: boolean;
  /** Hauteur d'un champ multiligne. */
  rows?: number;
};

/**
 * Champ texte : compteur `n/max` relie par `aria-describedby` (lu au focus,
 * pas annonce a chaque frappe), erreur sous le champ avec `aria-invalid`.
 * Pas de `maxlength` : on laisse depasser, le compteur et l'API signalent.
 */
export function TextField({
  name,
  label,
  value,
  onChange,
  error,
  max,
  hint,
  multiline = false,
  rows = 3,
}: Readonly<TextFieldProps>) {
  const over = max !== undefined && value.length > max;
  const describedBy = [
    hint && `${name}-hint`,
    max !== undefined && `${name}-count`,
    error && `${name}-error`,
  ]
    .filter(Boolean)
    .join(" ");
  const shared = {
    id: name,
    name,
    value,
    className: styles.input,
    "aria-invalid": over || error ? true : undefined,
    "aria-describedby": describedBy || undefined,
  };

  return (
    <div className={styles.field}>
      <label htmlFor={name} className={styles.label}>
        {label}
      </label>
      {hint ? (
        <p id={`${name}-hint`} className={styles.hint}>
          {hint}
        </p>
      ) : null}
      {multiline ? (
        <textarea
          {...shared}
          rows={rows}
          onChange={(event) => onChange(event.target.value)}
        />
      ) : (
        <input
          {...shared}
          type="text"
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {max !== undefined ? (
        <p
          id={`${name}-count`}
          className={styles.counter}
          data-state={over ? "error" : "ok"}
        >
          {value.length}/{max}
        </p>
      ) : null}
      {error ? (
        <p id={`${name}-error`} className={styles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

/**
 * Formulaire d'article, sur le modele d'`AvailabilityForm` : action serveur via
 * `useActionState`, `method="post"`, bouton desactive avant l'hydratation,
 * champs controles (React 19 reinitialiserait des champs non controles).
 *
 * Version et valeurs viennent toujours d'un meme instantane : celui de la page
 * (props) ou celui renvoye par le dernier enregistrement, le plus recent des
 * deux. Les champs sont remontes (`key`) quand l'instantane change : jamais
 * une version recente avec des valeurs anciennes, qui ecraseraient sans bruit
 * un changement concurrent.
 */
export function ArticleForm({
  article,
  role,
  categories,
  initial,
  initialMessage,
  pendingRevision = false,
}: Readonly<ArticleFormProps>) {
  const [state, action, pending] = useActionState<ArticleFormState, FormData>(
    saveArticle,
    INITIAL_FORM_STATE,
  );
  const fromProps: ArticleSnapshot | null =
    article === null
      ? null
      : { version: article.version, status: article.status, values: initial };
  const saved = state.article;
  const snapshot =
    saved !== undefined &&
    (fromProps === null || saved.version >= fromProps.version)
      ? saved
      : fromProps;

  return (
    <ArticleFormBody
      key={snapshot?.version ?? "new"}
      id={article?.id ?? null}
      snapshot={snapshot}
      initial={snapshot?.values ?? initial}
      role={role}
      categories={categories}
      initialMessage={initialMessage}
      pendingRevision={pendingRevision}
      state={state}
      action={action}
      pending={pending}
    />
  );
}

function ArticleFormBody({
  id,
  snapshot,
  initial,
  role,
  categories,
  initialMessage,
  pendingRevision,
  state,
  action,
  pending,
}: Readonly<{
  id: string | null;
  snapshot: ArticleSnapshot | null;
  initial: ArticleFormValues;
  role: Role;
  categories: ArticleFormProps["categories"];
  initialMessage?: string;
  pendingRevision: boolean;
  state: ArticleFormState;
  action: (data: FormData) => void;
  pending: boolean;
}>) {
  const article =
    id === null || snapshot === null
      ? null
      : { id, version: snapshot.version, status: snapshot.status };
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
    const first = ARTICLE_FIELDS.find((field) => state.errors[field]);
    if (first) {
      document.getElementById(FIELD_IDS[first])?.focus();
    }
  }, [state]);

  const set =
    <K extends keyof ArticleFormValues>(key: K) =>
    (value: ArticleFormValues[K]) =>
      setValues((current) => ({ ...current, [key]: value }));

  const { errors } = state;
  // Message apres redirection (`?cree=1`, `?revision=…`) : la region
  // `role="status"` est rendue vide, puis remplie apres l'hydratation, pour que
  // le lecteur d'ecran l'annonce (un texte present au chargement ne l'est pas).
  const shown =
    state === INITIAL_FORM_STATE
      ? { ...state, message: mounted ? (initialMessage ?? null) : null }
      : state;
  const isNew = article === null;
  const ownerOnline = role === "owner" && article?.status === "published";
  const canProposeRevision = ownerOnline && !pendingRevision;
  const categoryDescribedBy = errors.categoryId
    ? "categoryId-error"
    : undefined;

  return (
    <form
      ref={formRef}
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        startTransition(() => action(data));
      }}
      method="post"
      className={styles.form}
      noValidate
    >
      <input type="hidden" name="id" value={article?.id ?? ""} />
      <input
        type="hidden"
        name="version"
        value={article === null ? "" : String(article.version)}
      />

      <TextField
        name="title"
        label="Titre"
        value={values.title}
        onChange={set("title")}
        error={errors.title}
        max={120}
      />
      <TextField
        name="seoTitle"
        label="Titre de référencement (optionnel)"
        value={values.seoTitle}
        onChange={set("seoTitle")}
        error={errors.seoTitle}
        max={70}
      />
      <TextField
        name="slug"
        label="Slug"
        value={values.slug}
        onChange={set("slug")}
        error={errors.slug}
        hint={
          isNew
            ? "Minuscules, chiffres et tirets. Vide : déduit du titre."
            : "Minuscules, chiffres et tirets."
        }
      />
      <TextField
        name="description"
        label="Description"
        value={values.description}
        onChange={set("description")}
        error={errors.description}
        max={160}
        multiline
      />

      <div className={styles.field}>
        <label htmlFor="categoryId" className={styles.label}>
          Catégorie
        </label>
        <select
          id="categoryId"
          name="categoryId"
          className={styles.input}
          value={values.categoryId}
          onChange={(event) => set("categoryId")(event.target.value)}
          aria-invalid={errors.categoryId ? true : undefined}
          aria-describedby={categoryDescribedBy}
        >
          <option value="">Choisir une catégorie</option>
          {categories.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>
        {errors.categoryId ? (
          <p id="categoryId-error" className={styles.error}>
            {errors.categoryId}
          </p>
        ) : null}
      </div>

      <CoverField
        value={{ id: values.coverMediaId, url: values.coverUrl }}
        onChange={(cover: Cover) =>
          setValues((current) => ({
            ...current,
            coverMediaId: cover.id,
            coverUrl: cover.url,
          }))
        }
        error={errors.coverMediaId}
      />
      <TextField
        name="coverAlt"
        label="Texte alternatif"
        value={values.coverAlt}
        onChange={set("coverAlt")}
        error={errors.coverAlt}
        hint="Décrit l'image de couverture, obligatoire pour publier si une image est choisie."
      />

      <MarkdownField
        value={values.body}
        onChange={set("body")}
        error={errors.body}
      />

      {canProposeRevision ? (
        <label className={styles.checkbox}>
          <input type="checkbox" name="asRevision" />
          Proposer comme révision
        </label>
      ) : ownerOnline ? (
        <p className={styles.hint}>
          Une révision est en attente : approuvez-la ou refusez-la avant
          d&apos;en proposer une autre.
        </p>
      ) : null}

      <button
        type="submit"
        className={styles.button}
        disabled={pending || !mounted}
      >
        Enregistrer
      </button>

      <ActionAlert
        message={shown.message}
        formError={shown.formError}
        conflict={shown.conflict}
        reloadHref={
          article === null
            ? "/admin/articles/nouveau"
            : `/admin/articles/${article.id}`
        }
      />
    </form>
  );
}
