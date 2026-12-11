"use client";

import type { ReactNode } from "react";
import formStyles from "@/features/articles/ArticleForm.module.css";
import styles from "./FiguresField.module.css";
import {
  EMPTY_FIGURE,
  FIGURE_LABELS,
  MAX_FIGURES,
  type FigureValues,
} from "./fields";

type Errors = Readonly<Partial<Record<string, string>>>;

/**
 * Champ d'un element de liste. Son nom (`figures.1.value`) est lu par
 * `caseStudyContent` ; son erreur est la violation de l'API au chemin
 * correspondant (`figures[1].value`), reliee par `aria-describedby`.
 */
export function ItemInput({
  id,
  name,
  label,
  value,
  onChange,
  error,
  type = "text",
  inputMode,
}: Readonly<{
  id: string;
  name: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  type?: "text" | "date" | "url";
  inputMode?: "decimal" | "url";
}>) {
  const errorId = `${id}-error`;
  return (
    <div className={formStyles.field}>
      <label htmlFor={id} className={formStyles.label}>
        {label}
      </label>
      <input
        id={id}
        name={name}
        type={type}
        inputMode={inputMode}
        className={formStyles.input}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
      />
      {error ? (
        <p id={errorId} className={formStyles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}

/**
 * Liste saisie : un groupe numerote par element (« Chiffre 2 »), puis un
 * groupe vide pour en ajouter un tant que le maximum n'est pas atteint. Un
 * element laisse vide est retire a l'enregistrement. Pas de glisser-deposer.
 */
export function ItemFieldsets<T>({
  name,
  legend,
  itemLegend,
  addLegend,
  items,
  max,
  empty,
  onChange,
  error,
  children,
}: Readonly<{
  /** Nom de la liste (`figures`, `links`) : prefixe des champs et chemin de son erreur. */
  name: string;
  legend: string;
  itemLegend: string;
  addLegend: string;
  items: readonly T[];
  max: number;
  empty: T;
  onChange: (items: T[]) => void;
  /** Erreur de la liste entiere (« 8 éléments maximum. »). */
  error?: string;
  children: (item: T, index: number, update: (item: T) => void) => ReactNode;
}>) {
  const shown = items.length < max ? [...items, empty] : [...items];
  const update = (index: number) => (item: T) => {
    const next = [...items];
    next[index] = item;
    onChange(next);
  };
  return (
    <fieldset className={styles.list}>
      <legend className={formStyles.label}>{legend}</legend>
      <div className={styles.items}>
        {shown.map((item, index) => (
          <fieldset key={index} className={styles.item}>
            <legend className={styles.legend}>
              {index < items.length ? `${itemLegend} ${index + 1}` : addLegend}
            </legend>
            {children(item, index, update(index))}
          </fieldset>
        ))}
      </div>
      {error ? (
        // Focalisable : sans champ en erreur, le focus apres un refus vient ici.
        <p
          id={`${name}-error`}
          className={formStyles.error}
          tabIndex={-1}
          data-group-error=""
        >
          {error}
        </p>
      ) : null}
    </fieldset>
  );
}

/**
 * « Chiffres » d'une etude de cas : « Valeur » (virgule decimale acceptee),
 * « Unité », « Valeur approchée », « Libellé », « Date du chiffre » et
 * « Source (https) », un groupe par chiffre plus un groupe vide pour en
 * ajouter un.
 */
export function FiguresField({
  figures,
  onChange,
  errors,
}: Readonly<{
  figures: readonly FigureValues[];
  onChange: (figures: FigureValues[]) => void;
  errors: Errors;
}>) {
  return (
    <ItemFieldsets
      name="figures"
      legend="Chiffres"
      itemLegend="Chiffre"
      addLegend="Nouveau chiffre"
      items={figures}
      max={MAX_FIGURES}
      empty={EMPTY_FIGURE}
      onChange={onChange}
      error={errors.figures}
    >
      {(figure, index, update) => {
        const field = (key: keyof FigureValues) => ({
          id: `figures-${index}-${key}`,
          name: `figures.${index}.${key}`,
          label: FIGURE_LABELS[key],
          error: errors[`figures[${index}].${key}`],
        });
        const text = (key: Exclude<keyof FigureValues, "approximate">) => ({
          ...field(key),
          value: figure[key],
          onChange: (value: string) => update({ ...figure, [key]: value }),
        });
        const approximate = field("approximate");
        return (
          <>
            <ItemInput {...text("value")} inputMode="decimal" />
            <ItemInput {...text("unit")} />
            <div className={formStyles.field}>
              <label htmlFor={approximate.id} className={formStyles.checkbox}>
                <input
                  id={approximate.id}
                  name={approximate.name}
                  type="checkbox"
                  checked={figure.approximate}
                  onChange={(event) =>
                    update({ ...figure, approximate: event.target.checked })
                  }
                  aria-invalid={approximate.error ? true : undefined}
                  aria-describedby={
                    approximate.error ? `${approximate.id}-error` : undefined
                  }
                />
                {approximate.label}
              </label>
              {approximate.error ? (
                <p id={`${approximate.id}-error`} className={formStyles.error}>
                  {approximate.error}
                </p>
              ) : null}
            </div>
            <ItemInput {...text("label")} />
            <ItemInput {...text("asOf")} type="date" />
            <ItemInput {...text("sourceUrl")} type="url" inputMode="url" />
          </>
        );
      }}
    </ItemFieldsets>
  );
}
