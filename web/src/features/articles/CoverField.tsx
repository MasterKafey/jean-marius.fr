"use client";

import { useRef, useState, useTransition } from "react";
import { useMounted } from "@/lib/useMounted";
import { uploadCover } from "./actions";
import { GENERIC_ERROR } from "./messages";
import styles from "./ArticleForm.module.css";

export type Cover = { id: string; url: string };

const NO_COVER: Cover = { id: "", url: "" };

/**
 * Image de couverture : le fichier part tout de suite au serveur
 * (`uploadCover`), le formulaire ne garde que l'identifiant du media
 * (`coverMediaId`). Le champ fichier n'a pas de `name` : il ne part jamais avec
 * l'enregistrement de l'article.
 */
export function CoverField({
  value,
  onChange,
  error,
}: Readonly<{
  value: Cover;
  onChange: (cover: Cover) => void;
  /** Violation renvoyee par l'enregistrement (`coverMediaId`). */
  error?: string;
}>) {
  const mounted = useMounted();
  const [pending, startTransition] = useTransition();
  const [uploadError, setUploadError] = useState<string | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const message = uploadError ?? error ?? null;
  const describedBy = ["cover-hint", message && "cover-error"]
    .filter(Boolean)
    .join(" ");

  function upload(file: File) {
    const data = new FormData();
    data.set("file", file);
    startTransition(async () => {
      let result;
      try {
        result = await uploadCover(data);
      } catch {
        result = { error: GENERIC_ERROR };
      }
      if ("media" in result) {
        setUploadError(null);
        onChange(result.media);
      } else {
        setUploadError(result.error);
      }
      if (inputRef.current) {
        inputRef.current.value = "";
      }
    });
  }

  return (
    <div className={styles.field}>
      <label htmlFor="cover" className={styles.label}>
        Image de couverture
      </label>
      <p id="cover-hint" className={styles.hint}>
        JPEG, PNG ou WebP, 5 Mo maximum.
      </p>
      {value.url ? (
        // eslint-disable-next-line @next/next/no-img-element -- miniature servie par /media, dimensions inconnues
        <img
          src={value.url}
          alt="Aperçu de l'image de couverture"
          className={styles.thumbnail}
        />
      ) : null}
      <input
        ref={inputRef}
        id="cover"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        className={styles.file}
        disabled={pending || !mounted}
        aria-busy={pending || undefined}
        aria-invalid={message ? true : undefined}
        aria-describedby={describedBy}
        onChange={(event) => {
          const file = event.target.files?.[0];
          if (file) {
            upload(file);
          }
        }}
      />
      {value.id ? (
        <button
          type="button"
          className={styles.secondary}
          onClick={() => {
            setUploadError(null);
            onChange(NO_COVER);
          }}
        >
          Retirer l&apos;image
        </button>
      ) : null}
      <input type="hidden" name="coverMediaId" value={value.id} />
      {message ? (
        <p id="cover-error" className={styles.error}>
          {message}
        </p>
      ) : null}
    </div>
  );
}
