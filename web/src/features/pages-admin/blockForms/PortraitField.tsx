"use client";

import { useContext, useState, useTransition } from "react";
import { uploadCover } from "@/features/articles/actions";
import { GENERIC_ERROR } from "@/features/articles/messages";
import { useMounted } from "@/lib/useMounted";
import { fieldLabel } from "../blockLabels";
import formStyles from "@/features/articles/ArticleForm.module.css";
import { BlockFieldsContext, GroupError, TextInput } from "./fields";

const MAX_BYTES = 5 * 1024 * 1024;

/**
 * Portrait de l'accroche : l'image part tout de suite au serveur (comme la
 * couverture d'un article), le formulaire ne garde que son identifiant
 * (`portrait.mediaId`, champ cache). Le champ fichier n'a pas de `name`.
 */
export function PortraitField({
  defaultValue,
}: Readonly<{ defaultValue: { mediaId: string; alt: string } | null }>) {
  const block = useContext(BlockFieldsContext);
  const mounted = useMounted();
  const [pending, startTransition] = useTransition();
  const [mediaId, setMediaId] = useState(defaultValue?.mediaId ?? "");
  const [uploadError, setUploadError] = useState<string | null>(null);
  // Retirer le portrait vide aussi son texte alternatif : un alt sans image
  // serait refusé (422 sur portrait.mediaId) au prochain enregistrement.
  const [altCleared, setAltCleared] = useState(false);
  const path = "portrait.mediaId";
  const id = `block-${block.id}-portrait-mediaId`;
  const error = uploadError ?? block.errors[path] ?? null;
  const describedBy = [`${id}-state`, error && `${id}-error`]
    .filter(Boolean)
    .join(" ");

  function upload(file: File) {
    if (file.size > MAX_BYTES) {
      setUploadError("5 Mo maximum.");
      return;
    }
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
        setMediaId(result.media.id);
      } else {
        setUploadError(result.error);
      }
    });
  }

  return (
    <>
      <div className={formStyles.field}>
        <input
          type="hidden"
          name={`blocks.${block.index}.${path}`}
          value={mediaId}
        />
        <label htmlFor={id} className={formStyles.label}>
          {fieldLabel(block.type, path)}
        </label>
        <p id={`${id}-state`} className={formStyles.hint}>
          {mediaId === "" ? "Aucune image." : "Une image est choisie."}
        </p>
        <input
          id={id}
          type="file"
          accept="image/jpeg,image/png,image/webp"
          className={formStyles.file}
          disabled={pending || !mounted}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file) {
              upload(file);
            }
            event.target.value = "";
          }}
        />
        {mediaId !== "" ? (
          <button
            type="button"
            className={formStyles.secondary}
            disabled={pending || !mounted}
            onClick={() => {
              setMediaId("");
              setAltCleared(true);
            }}
          >
            Retirer le portrait
          </button>
        ) : null}
        {error ? (
          <p id={`${id}-error`} className={formStyles.error}>
            {error}
          </p>
        ) : null}
      </div>
      <TextInput
        key={altCleared ? "cleared" : "initial"}
        path="portrait.alt"
        defaultValue={altCleared ? "" : defaultValue?.alt}
        max={200}
      />
      <GroupError path="portrait" />
    </>
  );
}
