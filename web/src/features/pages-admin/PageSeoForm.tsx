"use client";

import { useState } from "react";
import { SEO_LABELS } from "./blockLabels";
import type { SeoField } from "./messages";
import formStyles from "@/features/articles/ArticleForm.module.css";
import styles from "./BlockEditor.module.css";

const MAX: Record<SeoField, number> = { seoTitle: 70, description: 160 };

function SeoInput({
  name,
  defaultValue,
  error,
  multiline = false,
}: Readonly<{
  name: SeoField;
  defaultValue: string;
  error?: string;
  multiline?: boolean;
}>) {
  const [value, setValue] = useState(defaultValue);
  const max = MAX[name];
  const over = value.length > max;
  const describedBy = [`${name}-count`, error && `${name}-error`]
    .filter(Boolean)
    .join(" ");
  const shared = {
    id: name,
    name,
    value,
    className: formStyles.input,
    "aria-invalid": over || error ? true : undefined,
    "aria-describedby": describedBy,
  };
  return (
    <div className={formStyles.field}>
      <label htmlFor={name} className={formStyles.label}>
        {SEO_LABELS[name]}
      </label>
      {multiline ? (
        <textarea
          {...shared}
          rows={3}
          onChange={(event) => setValue(event.target.value)}
        />
      ) : (
        <input
          {...shared}
          type="text"
          onChange={(event) => setValue(event.target.value)}
        />
      )}
      <p
        id={`${name}-count`}
        className={formStyles.counter}
        data-state={over ? "error" : "ok"}
      >
        {value.length}/{max}
      </p>
      {error ? (
        <p id={`${name}-error`} className={formStyles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

/**
 * Referencement de la page (« Titre de référencement (optionnel) »,
 * « Description »). Il fait partie du formulaire de l'editeur : chaque bouton
 * envoie la page entiere, rien de ce qui est saisi ici n'est perdu.
 */
export function PageSeoForm({
  seoTitle,
  description,
  errors,
}: Readonly<{
  seoTitle: string | null;
  description: string;
  errors: Partial<Record<SeoField, string>>;
}>) {
  return (
    <fieldset className={styles.seo}>
      <legend className={styles.legend}>Référencement</legend>
      <SeoInput
        name="seoTitle"
        defaultValue={seoTitle ?? ""}
        error={errors.seoTitle}
      />
      <SeoInput
        name="description"
        defaultValue={description}
        error={errors.description}
        multiline
      />
    </fieldset>
  );
}
