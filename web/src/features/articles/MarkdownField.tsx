"use client";

import {
  useRef,
  useState,
  useTransition,
  type KeyboardEvent,
  type ReactNode,
} from "react";
import "@/features/blog/Markdown.module.css";
import { renderPreview } from "./actions";
import styles from "./ArticleForm.module.css";

type Tab = "write" | "preview";

const TABS: { value: Tab; label: string }[] = [
  { value: "write", label: "Écrire" },
  { value: "preview", label: "Aperçu" },
];

/**
 * Corps en Markdown avec un onglet « Aperçu ». L'apercu est rendu sur le
 * serveur (`renderPreview`, meme `<Markdown>` que le blog) : le navigateur ne
 * recoit qu'un arbre React deja rendu, sans react-markdown ni lowlight.
 * Le textarea reste dans le formulaire quand l'apercu est affiche.
 */
export function MarkdownField({
  value,
  onChange,
  error,
}: Readonly<{
  value: string;
  onChange: (value: string) => void;
  error?: string;
}>) {
  const [tab, setTab] = useState<Tab>("write");
  const [preview, setPreview] = useState<ReactNode>(null);
  const [previewFailed, setPreviewFailed] = useState(false);
  const [pending, startTransition] = useTransition();
  // Seule la reponse de la derniere demande d'apercu est affichee.
  const lastRequest = useRef(0);
  const tabRefs = useRef<Record<Tab, HTMLButtonElement | null>>({
    write: null,
    preview: null,
  });

  function select(next: Tab) {
    setTab(next);
    if (next === "preview") {
      const source = value;
      setPreviewFailed(false);
      lastRequest.current += 1;
      const request = lastRequest.current;
      startTransition(async () => {
        try {
          const rendered = await renderPreview(source);
          if (request === lastRequest.current) {
            setPreview(rendered);
          }
        } catch {
          if (request === lastRequest.current) {
            setPreview(null);
            setPreviewFailed(true);
          }
        }
      });
    }
  }

  function onKeyDown(event: KeyboardEvent<HTMLButtonElement>) {
    const index = TABS.findIndex((t) => t.value === tab);
    let next: number | null = null;
    if (event.key === "ArrowRight") next = (index + 1) % TABS.length;
    if (event.key === "ArrowLeft")
      next = (index - 1 + TABS.length) % TABS.length;
    if (event.key === "Home") next = 0;
    if (event.key === "End") next = TABS.length - 1;
    const target = next === null ? undefined : TABS[next];
    if (target) {
      event.preventDefault();
      select(target.value);
      tabRefs.current[target.value]?.focus();
    }
  }

  const describedBy = ["body-hint", error && "body-error"]
    .filter(Boolean)
    .join(" ");

  return (
    <div className={styles.field}>
      <label htmlFor="body" className={styles.label}>
        Contenu (Markdown)
      </label>
      <div
        role="tablist"
        aria-label="Mode d'édition du contenu"
        className={styles.tabs}
      >
        {TABS.map((t) => (
          <button
            key={t.value}
            ref={(element) => {
              tabRefs.current[t.value] = element;
            }}
            type="button"
            role="tab"
            id={`body-tab-${t.value}`}
            aria-selected={tab === t.value}
            aria-controls={`body-panel-${t.value}`}
            tabIndex={tab === t.value ? 0 : -1}
            className={styles.tab}
            onClick={() => select(t.value)}
            onKeyDown={onKeyDown}
          >
            {t.label}
          </button>
        ))}
      </div>
      <div
        role="tabpanel"
        id="body-panel-write"
        aria-labelledby="body-tab-write"
        hidden={tab !== "write"}
      >
        <textarea
          id="body"
          name="body"
          rows={16}
          className={`${styles.input} ${styles.body}`}
          value={value}
          onChange={(event) => onChange(event.target.value)}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
        />
      </div>
      <div
        role="tabpanel"
        id="body-panel-preview"
        aria-labelledby="body-tab-preview"
        hidden={tab !== "preview"}
        aria-busy={pending || undefined}
        tabIndex={0}
        className={styles.preview}
      >
        {previewFailed ? (
          <p role="alert" className={styles.error}>
            Aperçu indisponible, réessayez.
          </p>
        ) : pending ? (
          <p className={styles.hint}>Chargement de l&apos;aperçu…</p>
        ) : (
          preview
        )}
      </div>
      <p id="body-hint" className={styles.hint}>
        Le HTML brut n&apos;est pas interprété.
      </p>
      {error ? (
        <p id="body-error" className={styles.error}>
          {error}
        </p>
      ) : null}
    </div>
  );
}
