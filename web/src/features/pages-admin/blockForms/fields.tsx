"use client";

import { createContext, useContext, useState, type ReactNode } from "react";
import { fieldLabel, isMarkdownField, ITEM_LABELS } from "../blockLabels";
import type { BlockLink, BlockType, CaseStudyOption } from "../types";
import formStyles from "@/features/articles/ArticleForm.module.css";
import styles from "../BlockEditor.module.css";

/**
 * Champs d'un bloc. Chaque champ connait son bloc par le contexte : son nom
 * (`blocks.<i>.<chemin>`, lu par `blockFormData`), son `id` (stable : base
 * sur l'id du bloc), son libelle (`blockLabels`, un par champ) et son erreur
 * (violation de l'API au meme chemin), reliee par `aria-describedby`.
 */
type BlockContext = {
  index: number;
  id: string;
  type: BlockType;
  errors: Readonly<Record<string, string>>;
};

export const BlockFieldsContext = createContext<BlockContext>({
  index: 0,
  id: "",
  type: "rich_text",
  errors: {},
});
const Context = BlockFieldsContext;

export function BlockFields({
  value,
  children,
}: Readonly<{ value: BlockContext; children: ReactNode }>) {
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

function useField(path: string) {
  const block = useContext(Context);
  const id = `block-${block.id}-${path.replaceAll(".", "-")}`;
  return {
    name: `blocks.${block.index}.${path}`,
    id,
    label: fieldLabel(block.type, path),
    error: block.errors[path],
    errorId: `${id}-error`,
    type: block.type,
  };
}

/** Erreur d'un groupe (liste, lien) : « Au moins un élément. », « 6 éléments maximum. ». */
export function GroupError({ path }: Readonly<{ path: string }>) {
  const { error, errorId } = useField(path);
  // Focalisable : sans champ en erreur, le focus apres un refus vient ici.
  return error ? (
    <p
      id={errorId}
      className={formStyles.error}
      tabIndex={-1}
      data-block-error=""
    >
      {error}
    </p>
  ) : null;
}

/**
 * Texte court ou long (Markdown : zone de texte en police fixe). Compteur
 * `n/max` lu au focus, erreur sous le champ avec `aria-invalid`. Pas de
 * `maxlength` : on laisse depasser, le compteur et l'API signalent.
 */
export function TextInput({
  path,
  defaultValue,
  max,
  multiline = false,
  inputMode,
}: Readonly<{
  path: string;
  defaultValue: string | null | undefined;
  max?: number;
  multiline?: boolean;
  inputMode?: "decimal";
}>) {
  const field = useField(path);
  const [value, setValue] = useState(defaultValue ?? "");
  const markdown = isMarkdownField(field.type, path);
  const over = max !== undefined && value.length > max;
  const describedBy = [
    max !== undefined && `${field.id}-count`,
    field.error && field.errorId,
  ]
    .filter(Boolean)
    .join(" ");
  const shared = {
    id: field.id,
    name: field.name,
    value,
    "aria-invalid": over || field.error ? true : undefined,
    "aria-describedby": describedBy || undefined,
  };

  return (
    <div className={formStyles.field}>
      <label htmlFor={field.id} className={formStyles.label}>
        {field.label}
      </label>
      {multiline || markdown ? (
        <textarea
          {...shared}
          className={`${formStyles.input} ${markdown ? formStyles.body : ""}`}
          rows={markdown ? 6 : 3}
          onChange={(event) => setValue(event.target.value)}
        />
      ) : (
        <input
          {...shared}
          type="text"
          inputMode={inputMode}
          className={formStyles.input}
          onChange={(event) => setValue(event.target.value)}
        />
      )}
      {max !== undefined ? (
        <p
          id={`${field.id}-count`}
          className={formStyles.counter}
          data-state={over ? "error" : "ok"}
        >
          {value.length}/{max}
        </p>
      ) : null}
      {field.error ? (
        <p id={field.errorId} className={formStyles.error}>
          {field.error}
        </p>
      ) : null}
    </div>
  );
}

export function Checkbox({
  path,
  defaultChecked,
}: Readonly<{ path: string; defaultChecked: boolean }>) {
  const field = useField(path);
  return (
    <div className={formStyles.field}>
      <label htmlFor={field.id} className={formStyles.checkbox}>
        <input
          id={field.id}
          type="checkbox"
          name={field.name}
          defaultChecked={defaultChecked}
          aria-invalid={field.error ? true : undefined}
          aria-describedby={field.error ? field.errorId : undefined}
        />
        {field.label}
      </label>
      <GroupError path={path} />
    </div>
  );
}

export function NumberInput({
  path,
  defaultValue,
  min,
  max,
}: Readonly<{ path: string; defaultValue: number; min: number; max: number }>) {
  const field = useField(path);
  return (
    <div className={formStyles.field}>
      <label htmlFor={field.id} className={formStyles.label}>
        {field.label}
      </label>
      <input
        id={field.id}
        name={field.name}
        type="number"
        inputMode="numeric"
        min={min}
        max={max}
        defaultValue={defaultValue}
        className={formStyles.input}
        aria-invalid={field.error ? true : undefined}
        aria-describedby={field.error ? field.errorId : undefined}
      />
      <GroupError path={path} />
    </div>
  );
}

/** « Étude de cas » : toutes les etudes, statut dans le libelle. */
export function CaseStudySelect({
  path,
  defaultValue,
  options,
  optional = false,
}: Readonly<{
  path: string;
  defaultValue: string | null;
  options: readonly CaseStudyOption[];
  optional?: boolean;
}>) {
  const field = useField(path);
  const known = options.some((option) => option.id === defaultValue);
  return (
    <div className={formStyles.field}>
      <label htmlFor={field.id} className={formStyles.label}>
        {field.label}
      </label>
      <select
        id={field.id}
        name={field.name}
        defaultValue={defaultValue ?? ""}
        className={formStyles.input}
        aria-invalid={field.error ? true : undefined}
        aria-describedby={field.error ? field.errorId : undefined}
      >
        <option value="">
          {optional ? "Aucune étude de cas" : "Choisir une étude de cas"}
        </option>
        {defaultValue && !known ? (
          <option value={defaultValue}>Étude de cas introuvable</option>
        ) : null}
        {options.map((option) => (
          <option key={option.id} value={option.id}>
            {option.label}
          </option>
        ))}
      </select>
      <GroupError path={path} />
    </div>
  );
}

/** Lien saisi : libelle et adresse (chemin du site, https:// ou mailto:). */
export function LinkFields({
  path,
  defaultValue,
}: Readonly<{ path: string; defaultValue: BlockLink | null }>) {
  return (
    <>
      <TextInput
        path={`${path}.label`}
        defaultValue={defaultValue?.label}
        max={40}
      />
      <TextInput
        path={`${path}.href`}
        defaultValue={defaultValue?.href}
        max={500}
      />
      <GroupError path={path} />
    </>
  );
}

/**
 * Liste d'elements : un groupe numerote par element (« Étape 2 »), puis un
 * groupe vide pour en ajouter un (tant que le maximum n'est pas atteint). Un
 * element laisse vide est retire a l'enregistrement. Pas de glisser-deposer.
 */
export function ItemList<T>({
  path,
  items,
  min = 1,
  max,
  empty,
  children,
}: Readonly<{
  path: string;
  items: readonly T[];
  /** Minimum exige par l'API : assez de lignes vides pour l'atteindre. */
  min?: number;
  max: number;
  /** Valeur de l'element vide a ajouter. */
  empty: T;
  children: (item: T, itemPath: string) => ReactNode;
}>) {
  const block = useContext(Context);
  const names = ITEM_LABELS[`${block.type}.${path}`] ?? {
    item: "Élément",
    add: "Nouvel élément",
  };
  const blanks = Math.min(Math.max(1, min - items.length), max - items.length);
  const shown = [...items, ...Array.from({ length: blanks }, () => empty)];
  return (
    <div className={styles.items}>
      {shown.map((item, index) => (
        <fieldset key={index} className={styles.item}>
          <legend className={styles.legend}>
            {index < items.length ? `${names.item} ${index + 1}` : names.add}
          </legend>
          {children(item, `${path}.${index}`)}
        </fieldset>
      ))}
      <GroupError path={path} />
    </div>
  );
}
