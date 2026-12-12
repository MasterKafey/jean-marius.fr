"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
} from "react";
import { ActionAlert } from "@/features/articles/ActionAlert";
import { TextField } from "@/features/articles/ArticleForm";
import { CoverField, type Cover } from "@/features/articles/CoverField";
import type { Role } from "@/features/articles/lifecycle";
import { MarkdownField } from "@/features/articles/MarkdownField";
import type { ArticleStatus } from "@/features/articles/statusLabel";
import { useUnsavedChanges } from "@/features/articles/unsavedChanges";
import { useMounted } from "@/lib/useMounted";
import formStyles from "@/features/articles/ArticleForm.module.css";
import { saveCaseStudy } from "./actions";
import {
  CASE_STUDY_LABELS as LABELS,
  EMPTY_LINK,
  LINK_LABELS,
  MAX_LINKS,
  type CaseStudyFormValues,
  type LinkValues,
} from "./fields";
import { FiguresField, ItemFieldsets, ItemInput } from "./FiguresField";
import {
  INITIAL_CASE_STUDY_STATE,
  type CaseStudyFormState,
  type CaseStudySnapshot,
} from "./messages";

const ADMIN_PATH = "/admin/realisations";

function sameValues(a: CaseStudyFormValues, b: CaseStudyFormValues): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

/** Erreur de la stack : sur la liste, ou sur l'une de ses lignes (`stack[2]`). */
function stackError(errors: CaseStudyFormState["errors"]): string | undefined {
  if (errors.stack) {
    return errors.stack;
  }
  const line = Object.keys(errors).find((key) => /^stack\[\d+\]$/.test(key));
  return line === undefined ? undefined : errors[line];
}

export type CaseStudyFormProps = {
  /** `null` : nouvelle etude de cas. */
  caseStudy: { id: string; version: number; status: ArticleStatus } | null;
  role: Role;
  initial: CaseStudyFormValues;
  /** Message affiche avant toute action (ex. apres une creation). */
  initialMessage?: string;
  /** Une revision attend : Jean l'approuve ou la refuse avant d'en proposer une. */
  pendingRevision?: boolean;
};

/**
 * Formulaire d'etude de cas, sur le modele d'`ArticleForm` : action serveur
 * via `useActionState`, champs controles, bouton desactive avant
 * l'hydratation. Version et valeurs viennent toujours d'un meme instantane
 * (props de la page ou dernier enregistrement, le plus recent) ; les champs
 * sont remontes (`key`) quand il change.
 */
export function CaseStudyForm({
  caseStudy,
  role,
  initial,
  initialMessage,
  pendingRevision = false,
}: Readonly<CaseStudyFormProps>) {
  const [state, action, pending] = useActionState<CaseStudyFormState, FormData>(
    saveCaseStudy,
    INITIAL_CASE_STUDY_STATE,
  );
  const fromProps: CaseStudySnapshot | null =
    caseStudy === null
      ? null
      : {
          version: caseStudy.version,
          status: caseStudy.status,
          values: initial,
        };
  const saved = state.caseStudy;
  const snapshot =
    saved !== undefined &&
    (fromProps === null || saved.version >= fromProps.version)
      ? saved
      : fromProps;

  return (
    <CaseStudyFormBody
      key={snapshot?.version ?? "new"}
      id={caseStudy?.id ?? null}
      snapshot={snapshot}
      initial={snapshot?.values ?? initial}
      role={role}
      initialMessage={initialMessage}
      pendingRevision={pendingRevision}
      state={state}
      action={action}
      pending={pending}
    />
  );
}

function CaseStudyFormBody({
  id,
  snapshot,
  initial,
  role,
  initialMessage,
  pendingRevision,
  state,
  action,
  pending,
}: Readonly<{
  id: string | null;
  snapshot: CaseStudySnapshot | null;
  initial: CaseStudyFormValues;
  role: Role;
  initialMessage?: string;
  pendingRevision: boolean;
  state: CaseStudyFormState;
  action: (data: FormData) => void;
  pending: boolean;
}>) {
  const caseStudy =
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

  // Apres un refus, le focus va au premier champ signale, dans l'ordre du
  // formulaire (un chiffre ou un lien compris), sinon a l'erreur de liste.
  useEffect(() => {
    if (Object.keys(state.errors).length === 0) {
      return;
    }
    formRef.current
      ?.querySelector<HTMLElement>(
        '[aria-invalid="true"]:not([type="hidden"]), [data-group-error]',
      )
      ?.focus();
  }, [state]);

  const set =
    <K extends keyof CaseStudyFormValues>(key: K) =>
    (value: CaseStudyFormValues[K]) =>
      setValues((current) => ({ ...current, [key]: value }));

  const { errors } = state;
  // Message apres redirection (`?cree=1`, `?revision=…`), annonce apres l'hydratation.
  const shown =
    state === INITIAL_CASE_STUDY_STATE
      ? { ...state, message: mounted ? (initialMessage ?? null) : null }
      : state;
  const isNew = caseStudy === null;
  const ownerOnline = role === "owner" && caseStudy?.status === "published";
  const canProposeRevision = ownerOnline && !pendingRevision;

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
      <input type="hidden" name="id" value={caseStudy?.id ?? ""} />
      <input
        type="hidden"
        name="version"
        value={caseStudy === null ? "" : String(caseStudy.version)}
      />

      <TextField
        name="title"
        label={LABELS.title}
        value={values.title}
        onChange={set("title")}
        error={errors.title}
        max={120}
      />
      <TextField
        name="seoTitle"
        label={LABELS.seoTitle}
        value={values.seoTitle}
        onChange={set("seoTitle")}
        error={errors.seoTitle}
        max={70}
      />
      <TextField
        name="slug"
        label={LABELS.slug}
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
        label={LABELS.description}
        value={values.description}
        onChange={set("description")}
        error={errors.description}
        max={160}
        multiline
      />
      <TextField
        name="client"
        label={LABELS.client}
        value={values.client}
        onChange={set("client")}
        error={errors.client}
        max={80}
      />
      <TextField
        name="period"
        label={LABELS.period}
        value={values.period}
        onChange={set("period")}
        error={errors.period}
        max={40}
        hint="Exemple : 2024 – 2026."
      />
      <TextField
        name="role"
        label={LABELS.role}
        value={values.role}
        onChange={set("role")}
        error={errors.role}
        max={80}
      />
      <TextField
        name="summary"
        label={LABELS.summary}
        value={values.summary}
        onChange={set("summary")}
        error={errors.summary}
        max={300}
        multiline
        hint="Affiché sur la carte de la liste des réalisations, obligatoire pour publier."
      />

      <MarkdownField
        value={values.body}
        onChange={set("body")}
        error={errors.body}
      />

      <TextField
        name="stack"
        label={LABELS.stack}
        value={values.stack}
        onChange={set("stack")}
        error={stackError(errors)}
        hint="20 technologies maximum, 40 caractères chacune."
        multiline
        rows={6}
      />

      <FiguresField
        figures={values.figures}
        onChange={set("figures")}
        errors={errors}
      />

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
        label={LABELS.coverAlt}
        value={values.coverAlt}
        onChange={set("coverAlt")}
        error={errors.coverAlt}
        max={200}
        hint="Décrit l'image de couverture, obligatoire pour publier si une image est choisie."
      />

      <ItemFieldsets<LinkValues>
        name="links"
        legend={LABELS.links}
        itemLegend="Lien"
        addLegend="Nouveau lien"
        items={values.links}
        max={MAX_LINKS}
        empty={EMPTY_LINK}
        onChange={set("links")}
        error={errors.links}
      >
        {(link, index, update) =>
          (["label", "href"] as const).map((key) => (
            <ItemInput
              key={key}
              id={`links-${index}-${key}`}
              name={`links.${index}.${key}`}
              label={LINK_LABELS[key]}
              value={link[key]}
              onChange={(value) => update({ ...link, [key]: value })}
              error={errors[`links[${index}].${key}`]}
            />
          ))
        }
      </ItemFieldsets>

      {canProposeRevision ? (
        <label className={formStyles.checkbox}>
          <input type="checkbox" name="asRevision" />
          Proposer comme révision
        </label>
      ) : ownerOnline ? (
        <p className={formStyles.hint}>
          Une révision est en attente : approuvez-la ou refusez-la avant
          d&apos;en proposer une autre.
        </p>
      ) : null}

      <button
        type="submit"
        className={formStyles.button}
        disabled={pending || !mounted}
      >
        Enregistrer
      </button>

      <ActionAlert
        message={shown.message}
        formError={shown.formError}
        conflict={shown.conflict}
        reloadHref={
          caseStudy === null
            ? `${ADMIN_PATH}/nouveau`
            : `${ADMIN_PATH}/${caseStudy.id}`
        }
      />
    </form>
  );
}
