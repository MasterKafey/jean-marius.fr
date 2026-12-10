"use client";

import {
  useEffect,
  useRef,
  useState,
  useTransition,
  type FormEvent,
} from "react";
import type { Role } from "@/features/articles/lifecycle";
import type { components } from "@/lib/api/schema";
import { useMounted } from "@/lib/useMounted";
import { createCategory, deleteCategory, renameCategory } from "./actions";
import type { CategoryResult } from "./messages";
import form from "@/features/articles/ArticleForm.module.css";
import styles from "./CategoryManager.module.css";

type Category = components["schemas"]["CategoryView"];
type Action = (data: FormData) => Promise<CategoryResult>;
/** Formulaire ouvert dans une ligne : renommage ou confirmation de suppression. */
type Open = { id: string; mode: "rename" | "delete" } | null;
/** Dernier resultat et le formulaire qui l'a produit (`create` ou l'id de la ligne). */
type Outcome = { target: string; result: CategoryResult } | null;

const CREATE = "create";

function articleCount(count: number): string {
  return `${count} article${count > 1 ? "s" : ""}`;
}

function Alert({ message }: Readonly<{ message: string | null }>) {
  return message ? (
    <p role="alert" className={form.alert}>
      <span className={form.alertText}>{message}</span>
    </p>
  ) : null;
}

/**
 * Liste des categories (nom, slug, nombre d'articles) et creation. Jean seul
 * renomme et supprime, dans la ligne (pas de boite de dialogue) ; les boutons
 * de ligne portent le nom de la categorie dans leur nom accessible.
 */
export function CategoryManager({
  categories,
  role,
}: Readonly<{ categories: readonly Category[]; role: Role }>) {
  const owner = role === "owner";
  const mounted = useMounted();
  const [pending, startTransition] = useTransition();
  const [outcome, setOutcome] = useState<Outcome>(null);
  const [open, setOpen] = useState<Open>(null);
  const [name, setName] = useState("");
  const [newName, setNewName] = useState("");
  const listHeading = useRef<HTMLHeadingElement>(null);
  const renameInput = useRef<HTMLInputElement>(null);
  const confirmButton = useRef<HTMLButtonElement>(null);
  const disabled = pending || !mounted;

  useEffect(() => {
    if (open?.mode === "rename") {
      renameInput.current?.focus();
    } else if (open?.mode === "delete") {
      confirmButton.current?.focus();
    }
  }, [open]);

  const resultFor = (target: string) =>
    outcome?.target === target ? outcome.result : null;

  /** Un seul appel par envoi, jamais de nouvel essai automatique. */
  function submit(
    event: FormEvent<HTMLFormElement>,
    target: string,
    action: Action,
    onSuccess: () => void,
  ) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    startTransition(async () => {
      const result = await action(data);
      setOutcome({ target, result });
      if (result.ok) {
        onSuccess();
      }
    });
  }

  function openRow(category: Category, mode: "rename" | "delete") {
    setOutcome(null);
    setNewName(category.name);
    setOpen({ id: category.id, mode });
  }

  // Apres un renommage ou une suppression, le focus revient a la liste
  // (la ligne ou son formulaire disparaissent).
  const closeRow = () => {
    setOpen(null);
    listHeading.current?.focus();
  };

  const created = resultFor(CREATE);
  const createError = created?.fieldError ?? null;

  return (
    <div className={styles.manager}>
      <section aria-labelledby="new-category" className={styles.section}>
        <h2 id="new-category" className={styles.heading}>
          Nouvelle catégorie
        </h2>
        <form
          onSubmit={(event) =>
            submit(event, CREATE, createCategory, () => setName(""))
          }
          method="post"
          className={styles.create}
          noValidate
        >
          <div className={form.field}>
            <label htmlFor="category-name" className={form.label}>
              Nom
            </label>
            <input
              id="category-name"
              name="name"
              type="text"
              className={form.input}
              value={name}
              onChange={(event) => setName(event.target.value)}
              aria-invalid={createError ? true : undefined}
              aria-describedby={createError ? "category-name-error" : undefined}
            />
            {createError ? (
              <p id="category-name-error" className={form.error}>
                {createError}
              </p>
            ) : null}
          </div>
          <button type="submit" className={form.button} disabled={disabled}>
            Créer la catégorie
          </button>
          <Alert message={created?.formError ?? null} />
        </form>
      </section>

      <p role="status" aria-live="polite" className={form.success}>
        {outcome?.result.message ?? null}
      </p>

      <section aria-labelledby="all-categories" className={styles.section}>
        <h2
          id="all-categories"
          ref={listHeading}
          tabIndex={-1}
          className={styles.heading}
        >
          Toutes les catégories
        </h2>
        {categories.length === 0 ? (
          <p>Aucune catégorie.</p>
        ) : (
          <ul aria-labelledby="all-categories" className={styles.list}>
            {categories.map((category) => {
              const row = resultFor(category.id);
              const mode = open?.id === category.id ? open.mode : null;
              const inputId = `rename-${category.id}`;
              const errorId = `${inputId}-error`;
              const renameError = mode === "rename" ? row?.fieldError : null;

              return (
                <li key={category.id} className={styles.row}>
                  <div className={styles.info}>
                    <p className={styles.name}>{category.name}</p>
                    <p className={styles.meta}>
                      <span>Slug : {category.slug}</span>
                      <span>{articleCount(category.articleCount)}</span>
                    </p>
                  </div>

                  {owner && mode === null ? (
                    <div className={form.buttons}>
                      <button
                        type="button"
                        className={form.secondary}
                        disabled={disabled}
                        aria-label={`Renommer ${category.name}`}
                        onClick={() => openRow(category, "rename")}
                      >
                        Renommer
                      </button>
                      <button
                        type="button"
                        className={form.danger}
                        disabled={disabled}
                        aria-label={`Supprimer ${category.name}`}
                        onClick={() => openRow(category, "delete")}
                      >
                        Supprimer
                      </button>
                    </div>
                  ) : null}

                  {owner && mode === "rename" ? (
                    <form
                      onSubmit={(event) =>
                        submit(event, category.id, renameCategory, closeRow)
                      }
                      method="post"
                      className={styles.inline}
                      noValidate
                    >
                      <input type="hidden" name="id" value={category.id} />
                      <div className={form.field}>
                        <label htmlFor={inputId} className={form.label}>
                          Nouveau nom
                          <span className={styles.srOnly}>
                            {` de ${category.name}`}
                          </span>
                        </label>
                        <input
                          ref={renameInput}
                          id={inputId}
                          name="name"
                          type="text"
                          className={form.input}
                          value={newName}
                          onChange={(event) => setNewName(event.target.value)}
                          aria-invalid={renameError ? true : undefined}
                          aria-describedby={renameError ? errorId : undefined}
                        />
                        {renameError ? (
                          <p id={errorId} className={form.error}>
                            {renameError}
                          </p>
                        ) : null}
                      </div>
                      <div className={form.buttons}>
                        <button
                          type="submit"
                          className={form.button}
                          disabled={disabled}
                          aria-label={`Enregistrer le nom de ${category.name}`}
                        >
                          Enregistrer
                        </button>
                        <button
                          type="button"
                          className={form.secondary}
                          aria-label={`Annuler le renommage de ${category.name}`}
                          onClick={() => setOpen(null)}
                        >
                          Annuler
                        </button>
                      </div>
                    </form>
                  ) : null}

                  {owner && mode === "delete" ? (
                    <form
                      onSubmit={(event) =>
                        submit(event, category.id, deleteCategory, closeRow)
                      }
                      method="post"
                      className={form.confirm}
                      noValidate
                    >
                      <input type="hidden" name="id" value={category.id} />
                      <p className={form.alertText}>
                        La suppression est définitive.
                      </p>
                      <div className={form.buttons}>
                        <button
                          ref={confirmButton}
                          type="submit"
                          className={form.danger}
                          disabled={disabled}
                          aria-label={`Confirmer la suppression de ${category.name}`}
                        >
                          Confirmer la suppression
                        </button>
                        <button
                          type="button"
                          className={form.secondary}
                          aria-label={`Annuler la suppression de ${category.name}`}
                          onClick={() => setOpen(null)}
                        >
                          Annuler
                        </button>
                      </div>
                    </form>
                  ) : null}

                  <Alert message={row?.formError ?? null} />
                </li>
              );
            })}
          </ul>
        )}
      </section>
    </div>
  );
}
