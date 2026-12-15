"use client";

import {
  startTransition,
  useActionState,
  useEffect,
  useRef,
  useState,
  type KeyboardEvent,
  type ReactNode,
  type Ref,
  type RefObject,
} from "react";
import type { Role } from "@/features/articles/lifecycle";
import { useMounted } from "@/lib/useMounted";
import { savePage } from "./actions";
import { BlockForm } from "./blockForms/BlockForm";
import { BlockFields } from "./blockForms/fields";
import { BLOCK_TYPE_LABELS, BLOCK_TYPES, blockSummary } from "./blockLabels";
import {
  INITIAL_PAGE_FORM_STATE,
  type PageFormState,
  type PageSnapshot,
} from "./messages";
import { PageSeoForm } from "./PageSeoForm";
import type { Block, CaseStudyOption, PageContent, PageKey } from "./types";
import formStyles from "@/features/articles/ArticleForm.module.css";
import styles from "./BlockEditor.module.css";

export type BlockEditorProps = {
  pageKey: PageKey;
  /** Version et contenu d'une meme lecture de la page. */
  version: number;
  content: PageContent;
  role: Role;
  caseStudies: readonly CaseStudyOption[];
  /** Message affiche avant toute action (ex. apres la decision sur une revision). */
  initialMessage?: string;
  /** Une revision attend : Jean l'approuve ou la refuse avant d'en proposer une. */
  pendingRevision?: boolean;
};

/** Violations d'un bloc qui ne visent aucun de ses champs (le bloc lui-meme). */
const BLOCK_LEVEL = ["", "id", "type"];

/**
 * Editeur d'une page : referencement puis blocs, dans un seul formulaire
 * (`method="post"`, action serveur `savePage`). Chaque bouton (« Enregistrer »,
 * « Monter », « Descendre », « Supprimer le bloc », « Ajouter un bloc »)
 * envoie toute la page avec la version rendue et son `intent`.
 *
 * Le formulaire repart toujours d'un instantane (version + contenu) : celui
 * de la page, ou celui de la derniere reponse s'il n'est pas plus ancien
 * (enregistre, ou refuse et garde pour ne rien perdre). Il est remonte
 * (`key`) a chaque nouvel instantane : jamais une version recente avec des
 * valeurs anciennes.
 */
export function BlockEditor(props: Readonly<BlockEditorProps>) {
  const [state, action, pending] = useActionState<PageFormState, FormData>(
    savePage,
    INITIAL_PAGE_FORM_STATE,
  );
  const fromState =
    state.snapshot !== undefined && state.snapshot.version >= props.version
      ? state.snapshot
      : null;
  const snapshot: PageSnapshot = fromState ?? {
    version: props.version,
    content: props.content,
    saved: true,
  };
  // Survit au remontage du formulaire : ou remettre le focus apres un succes.
  const focusAfter = useRef<FocusTarget | null>(null);

  return (
    <EditorForm
      key={fromState ? (state.nonce ?? "state") : `v${props.version}`}
      {...props}
      snapshot={snapshot}
      focusAfter={focusAfter}
      // Erreurs d'un instantane depasse (page rechargee entre-temps) : ignorees.
      state={
        fromState || state.snapshot === undefined
          ? state
          : { ...state, errors: {}, blockErrors: {} }
      }
      action={action}
      pending={pending}
    />
  );
}

/**
 * Cible du focus apres un enregistrement reussi (le formulaire est remonte,
 * le bouton presse n'existe plus) : le bloc deplace, le bloc ajoute (celui
 * dont l'id n'existait pas), le titre « Blocs » apres une suppression,
 * « Enregistrer » sinon.
 */
type FocusTarget =
  { kind: "element"; id: string } | { kind: "added"; known: readonly string[] };

type ButtonExtra = {
  disabled?: boolean;
  id?: string;
  /** Resume du bloc vise, ajoute au nom accessible (« Monter : 2. Étapes — Méthode »). */
  block?: string;
};

type ButtonFactory = (
  value: string,
  label: string,
  className: string | undefined,
  extra?: ButtonExtra,
  ref?: Ref<HTMLButtonElement>,
) => ReactNode;

/**
 * Nom accessible d'un bouton de bloc : le texte visible (« Monter ») puis le
 * bloc vise. Sans lui, tous les boutons « Monter » d'une page porteraient le
 * meme nom. Le nom commence par le texte visible (commande vocale).
 */
function blockLabel(label: string, block?: string): string | undefined {
  return block === undefined ? undefined : `${label} : ${block}`;
}

const BLOCKS_HEADING_ID = "page-blocks";
const SAVE_ID = "page-save";
const summaryId = (blockId: string) => `block-${blockId}-summary`;

function focusTarget(intent: string, blocks: readonly Block[]): FocusTarget {
  const match = /^(up|down|delete):(\d+)$/.exec(intent);
  const block = match ? blocks[Number(match[2])] : undefined;
  if (intent === "add") {
    return { kind: "added", known: blocks.map((known) => known.id) };
  }
  if (match?.[1] === "delete") {
    return { kind: "element", id: BLOCKS_HEADING_ID };
  }
  return { kind: "element", id: block ? summaryId(block.id) : SAVE_ID };
}

function restoreFocus(target: FocusTarget, blocks: readonly Block[]): void {
  const added =
    target.kind === "added"
      ? blocks.find((block) => !target.known.includes(block.id))
      : undefined;
  const id =
    target.kind === "element"
      ? target.id
      : added
        ? summaryId(added.id)
        : SAVE_ID;
  document.getElementById(id)?.focus();
}

function EditorForm({
  pageKey,
  role,
  caseStudies,
  initialMessage,
  pendingRevision = false,
  snapshot,
  focusAfter,
  state,
  action,
  pending,
}: Readonly<
  BlockEditorProps & {
    snapshot: PageSnapshot;
    focusAfter: RefObject<FocusTarget | null>;
    state: PageFormState;
    action: (data: FormData) => void;
    pending: boolean;
  }
>) {
  const mounted = useMounted();
  const disabled = pending || !mounted;
  const formRef = useRef<HTMLFormElement>(null);
  const saveRef = useRef<HTMLButtonElement>(null);
  const alertRef = useRef<HTMLDivElement>(null);
  const intent = useRef("save");
  const [asRevision, setAsRevision] = useState(false);
  const { content } = snapshot;
  const path = `/admin/pages/${pageKey}`;

  useEffect(() => {
    formRef.current?.setAttribute("data-hydrated", "true");
  }, []);

  // Apres un succes : focus sur le bloc deplace ou ajoute. Apres un refus :
  // focus sur le premier champ signale (son bloc est ouvert), sinon sur
  // l'alerte.
  useEffect(() => {
    const target = focusAfter.current;
    if (target !== null && state.snapshot !== undefined) {
      focusAfter.current = null;
      if (state.snapshot.saved) {
        restoreFocus(target, state.snapshot.content.blocks);
        return;
      }
    }
    const placed =
      Object.keys(state.errors).length > 0 ||
      Object.keys(state.blockErrors).length > 0;
    const invalid = placed
      ? formRef.current?.querySelector<HTMLElement>(
          "[aria-invalid='true'], [data-block-error]",
        )
      : null;
    if (invalid) {
      invalid.focus();
    } else if (state.formError) {
      alertRef.current?.focus();
    }
  }, [state, focusAfter]);

  const caseStudyTitle = (id: string) =>
    caseStudies.find((study) => study.id === id)?.label;
  const message =
    state === INITIAL_PAGE_FORM_STATE
      ? mounted
        ? (initialMessage ?? null)
        : null
      : state.message;

  // Entree dans un champ : « Enregistrer », jamais le premier bouton du
  // formulaire (« Monter » du premier bloc).
  const onKeyDown = (event: KeyboardEvent<HTMLFormElement>) => {
    const target = event.target;
    if (
      event.key === "Enter" &&
      target instanceof HTMLInputElement &&
      target.type !== "checkbox" &&
      target.type !== "file"
    ) {
      event.preventDefault();
      if (!disabled && saveRef.current) {
        formRef.current?.requestSubmit(saveRef.current);
      }
    }
  };

  const button = (
    value: string,
    label: string,
    className: string | undefined,
    extra: ButtonExtra = {},
    ref?: Ref<HTMLButtonElement>,
  ) => (
    <button
      ref={ref}
      id={extra.id}
      type="submit"
      name="intent"
      value={value}
      className={className}
      disabled={disabled || extra.disabled === true}
      aria-label={blockLabel(label, extra.block)}
      onClick={() => {
        intent.current = value;
      }}
    >
      {label}
    </button>
  );

  return (
    <form
      ref={formRef}
      onSubmit={(event) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const submitter = (event.nativeEvent as SubmitEvent).submitter;
        const value =
          submitter instanceof HTMLButtonElement && submitter.value !== ""
            ? submitter.value
            : intent.current;
        data.set("intent", value);
        focusAfter.current = focusTarget(value, content.blocks);
        startTransition(() => action(data));
      }}
      onKeyDown={onKeyDown}
      method="post"
      className={formStyles.form}
      noValidate
    >
      <input type="hidden" name="key" value={pageKey} />
      <input type="hidden" name="version" value={String(snapshot.version)} />

      <PageSeoForm
        seoTitle={content.seoTitle}
        description={content.description}
        errors={state.errors}
      />

      <h2 id={BLOCKS_HEADING_ID} tabIndex={-1} className={styles.heading}>
        Blocs
      </h2>
      <p className={formStyles.hint}>
        Ajouter, monter, descendre ou supprimer un bloc enregistre aussitôt
        toute la page, avec les modifications en cours.
      </p>
      {content.blocks.length === 0 ? (
        <p>Aucun bloc.</p>
      ) : (
        <ol className={styles.blocks}>
          {content.blocks.map((block, index) => (
            <li key={block.id}>
              <BlockItem
                block={block}
                index={index}
                last={index === content.blocks.length - 1}
                errors={state.blockErrors[block.id] ?? {}}
                caseStudies={caseStudies}
                summary={blockSummary(index, block, caseStudyTitle)}
                button={button}
                confirmDelete={role === "owner" && !asRevision}
                disabled={disabled}
              />
            </li>
          ))}
        </ol>
      )}

      <div className={styles.add}>
        <div className={formStyles.field}>
          <label htmlFor="newBlockType" className={formStyles.label}>
            Type de bloc
          </label>
          <select
            id="newBlockType"
            name="newBlockType"
            className={formStyles.input}
            defaultValue="rich_text"
          >
            {BLOCK_TYPES.map((type) => (
              <option key={type} value={type}>
                {BLOCK_TYPE_LABELS[type]}
              </option>
            ))}
          </select>
        </div>
        {button("add", "Ajouter un bloc", formStyles.secondary)}
      </div>

      {role === "owner" && pendingRevision ? (
        <p className={formStyles.hint}>
          Une révision est en attente : approuvez-la ou refusez-la avant
          d&apos;en proposer une autre.
        </p>
      ) : role === "owner" ? (
        <label htmlFor="asRevision" className={formStyles.checkbox}>
          <input
            id="asRevision"
            type="checkbox"
            name="asRevision"
            checked={asRevision}
            onChange={(event) => setAsRevision(event.target.checked)}
          />
          Proposer comme révision
        </label>
      ) : (
        <p className={formStyles.hint}>
          Vos enregistrements deviennent une révision : Jean doit la valider.
        </p>
      )}

      {button(
        "save",
        "Enregistrer",
        formStyles.button,
        { id: SAVE_ID },
        saveRef,
      )}

      <p role="status" className={formStyles.success}>
        {message}
      </p>
      {state.formError ? (
        <div
          ref={alertRef}
          role="alert"
          tabIndex={-1}
          className={formStyles.alert}
        >
          <p className={formStyles.alertText}>{state.formError}</p>
          {state.conflict ? (
            <a href={path} className={formStyles.reload}>
              Recharger
            </a>
          ) : null}
        </div>
      ) : null}
    </form>
  );
}

function BlockItem({
  block,
  index,
  last,
  errors,
  caseStudies,
  summary,
  button,
  confirmDelete,
  disabled,
}: Readonly<{
  block: Block;
  index: number;
  last: boolean;
  errors: Readonly<Record<string, string>>;
  caseStudies: readonly CaseStudyOption[];
  summary: string;
  button: ButtonFactory;
  /** Jean, hors revision : la suppression touche la page en ligne, on confirme. */
  confirmDelete: boolean;
  disabled: boolean;
}>) {
  const ownSummary = summaryId(block.id);
  const [confirming, setConfirming] = useState(false);
  const confirmRef = useRef<HTMLButtonElement>(null);
  const deleteRef = useRef<HTMLButtonElement>(null);
  // « Annuler » retire le bouton focalisé : le focus revient sur « Supprimer le bloc ».
  const cancelled = useRef(false);
  useEffect(() => {
    if (confirming) {
      confirmRef.current?.focus();
    } else if (cancelled.current) {
      cancelled.current = false;
      deleteRef.current?.focus();
    }
  }, [confirming]);
  const asking = confirming && confirmDelete;
  const blockErrors = BLOCK_LEVEL.flatMap((path) =>
    errors[path] ? [errors[path]] : [],
  );
  const hasErrors = Object.keys(errors).length > 0;

  return (
    <details className={styles.block} open={hasErrors || undefined}>
      <summary id={ownSummary} className={styles.summary}>
        {summary}
      </summary>
      <div className={styles.body}>
        <input type="hidden" name={`blocks.${index}.id`} value={block.id} />
        <input type="hidden" name={`blocks.${index}.type`} value={block.type} />
        <p className={styles.anchor}>Ancre : #{block.id}</p>
        {blockErrors.length > 0 ? (
          <p className={formStyles.error} tabIndex={-1} data-block-error="">
            {blockErrors.join(" ")}
          </p>
        ) : null}
        <BlockFields value={{ index, id: block.id, type: block.type, errors }}>
          <BlockForm block={block} caseStudies={caseStudies} />
        </BlockFields>
        <div className={formStyles.buttons}>
          {button(`up:${index}`, "Monter", formStyles.secondary, {
            disabled: index === 0,
            block: summary,
          })}
          {button(`down:${index}`, "Descendre", formStyles.secondary, {
            disabled: last,
            block: summary,
          })}
          {!confirmDelete ? (
            button(`delete:${index}`, "Supprimer le bloc", formStyles.danger, {
              block: summary,
            })
          ) : asking ? null : (
            <button
              type="button"
              className={formStyles.danger}
              disabled={disabled}
              aria-label={blockLabel("Supprimer le bloc", summary)}
              ref={deleteRef}
              onClick={() => setConfirming(true)}
            >
              Supprimer le bloc
            </button>
          )}
        </div>
        {asking ? (
          <div className={formStyles.confirm}>
            <p className={formStyles.alertText}>
              Le bloc sera retiré de la page en ligne.
            </p>
            <div className={formStyles.buttons}>
              {button(
                `delete:${index}`,
                "Confirmer la suppression",
                formStyles.danger,
                { block: summary },
                confirmRef,
              )}
              <button
                type="button"
                className={formStyles.secondary}
                aria-label={blockLabel("Annuler", summary)}
                onClick={() => {
                  cancelled.current = true;
                  setConfirming(false);
                }}
              >
                Annuler
              </button>
            </div>
          </div>
        ) : null}
      </div>
    </details>
  );
}
