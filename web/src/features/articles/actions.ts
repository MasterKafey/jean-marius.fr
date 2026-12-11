"use server";

import { createElement, type ReactNode } from "react";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import {
  currentAdminPath,
  loginUrl,
  sessionForAction,
} from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import { Markdown } from "@/features/blog/Markdown";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";
import { UUID } from "@/lib/uuid";
import {
  ARTICLE_FIELDS,
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  GENERIC_ERROR,
  INVALID_DATE,
  NOT_FOUND_MESSAGE,
  REVISION_SAVED_MESSAGE,
  SAVED_MESSAGE,
  UNCHANGED_MESSAGE,
  type ActionState,
  type ArticleField,
  type ArticleFormState,
  type CoverUploadResult,
  type LifecycleState,
} from "./messages";
import { initialValues } from "./formValues";
import { toIso } from "./parisDateTime";

const LIST_PATH = "/admin/articles";
const NEW_PATH = "/admin/articles/nouveau";
const MAX_COVER_BYTES = 5 * 1024 * 1024;
const MAX_BODY = 100_000;

type Violation = components["schemas"]["Violations"]["violations"][number];
type ApiResult = { error?: unknown; response: Response };

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

function orNull(value: string): string | null {
  return value.trim() === "" ? null : value;
}

/** Version rendue avec la page ; une valeur absente part telle quelle et l'API repond 422. */
function version(data: FormData): number {
  return Number.parseInt(text(data, "version"), 10);
}

function articlePath(id: string): string {
  return UUID.test(id) ? `${LIST_PATH}/${id}` : LIST_PATH;
}

function state<F extends string>(
  overrides: Partial<ActionState<F>>,
): ActionState<F> {
  return {
    message: null,
    errors: {},
    formError: null,
    conflict: false,
    ...overrides,
  };
}

function violationsOf(error: unknown): Violation[] {
  const list = (error as { violations?: unknown } | undefined)?.violations;
  return Array.isArray(list) ? (list as Violation[]) : [];
}

/**
 * Traduit une reponse en echec : 401 renvoie au login, 403 et 409 ont leur
 * message exact, 422 range chaque violation sous son champ (ou dans l'alerte
 * du formulaire si le champ n'y figure pas ; s'il n'y a que des erreurs de
 * champ, l'alerte resume « Corrigez les champs signalés. »). Jamais de nouvel
 * essai.
 */
async function failure<F extends string>(
  result: ApiResult,
  fields: readonly F[],
  path: string | null,
  context: string,
  notFoundMessage: string = NOT_FOUND_MESSAGE,
): Promise<ActionState<F>> {
  const { status } = result.response;
  if (status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(path));
  }
  if (status === 403) {
    return state({ formError: FORBIDDEN_MESSAGE });
  }
  if (status === 404) {
    return state({ formError: notFoundMessage });
  }
  if (status === 409) {
    return state({ formError: CONFLICT_MESSAGE, conflict: true });
  }
  if (status === 422) {
    const errors: Partial<Record<F, string>> = {};
    const others: string[] = [];
    for (const violation of violationsOf(result.error)) {
      const field = violation.field as F;
      if ((fields as readonly string[]).includes(field)) {
        errors[field] ??= violation.message;
      } else if (!others.includes(violation.message)) {
        others.push(violation.message);
      }
    }
    const hasFieldErrors = Object.keys(errors).length > 0;
    return state({
      errors,
      formError:
        others.length > 0
          ? others.join(" ")
          : hasFieldErrors
            ? FIX_FIELDS_MESSAGE
            : GENERIC_ERROR,
    });
  }
  console.error(`${context}: unexpected API response (${status})`);
  return state({ formError: GENERIC_ERROR });
}

async function call<T extends ApiResult>(
  request: () => Promise<T>,
  context: string,
): Promise<T | null> {
  try {
    return await request();
  } catch {
    console.error(`${context}: API unreachable`);
    return null;
  }
}

const OUTCOME_MESSAGES: Record<components["schemas"]["EditOutcome"], string> = {
  applied: SAVED_MESSAGE,
  revision_saved: REVISION_SAVED_MESSAGE,
  unchanged: UNCHANGED_MESSAGE,
};

/**
 * Cree un brouillon (sans `id`) ou enregistre un article existant avec la
 * version rendue. Apres un enregistrement, la page est re-rendue avec la
 * nouvelle version (`revalidatePath`) ; apres une creation, on ouvre l'article.
 */
export async function saveArticle(
  _prev: ArticleFormState,
  data: FormData,
): Promise<ArticleFormState> {
  const id = text(data, "id");
  const isNew = id === "";
  const path = isNew ? NEW_PATH : articlePath(id);
  const session = await sessionForAction(path);
  if (session === null || (!isNew && !UUID.test(id))) {
    return state({ formError: GENERIC_ERROR });
  }

  const content = {
    title: text(data, "title"),
    seoTitle: orNull(text(data, "seoTitle")),
    slug: text(data, "slug"),
    description: text(data, "description"),
    categoryId: orNull(text(data, "categoryId")),
    coverMediaId: orNull(text(data, "coverMediaId")),
    coverAlt: orNull(text(data, "coverAlt")),
    body: text(data, "body"),
  };
  const api = adminApi(session.token);

  if (isNew) {
    // Slug vide : l'API le deduit du titre.
    const { slug, ...rest } = content;
    const body = slug.trim() === "" ? rest : content;
    const result = await call(
      () =>
        api.POST("/api/admin/articles", {
          body: body as components["schemas"]["ArticleContentInput"],
        }),
      "saveArticle",
    );
    if (result === null) {
      return state({ formError: GENERIC_ERROR });
    }
    if (!result.response.ok || result.data === undefined) {
      return failure(result, ARTICLE_FIELDS, path, "saveArticle");
    }
    revalidatePath(LIST_PATH);
    redirect(`${LIST_PATH}/${result.data.id}?cree=1`);
  }

  const result = await call(
    () =>
      api.PUT("/api/admin/articles/{id}", {
        params: { path: { id } },
        body: {
          version: version(data),
          changes: content,
          asRevision: data.get("asRevision") === "on",
        },
      }),
    "saveArticle",
  );
  if (result === null) {
    return state({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok || result.data === undefined) {
    return failure(result, ARTICLE_FIELDS, path, "saveArticle");
  }
  revalidatePath(path);
  const saved = result.data.article;
  // Le formulaire repart de cet article : version et valeurs de la meme reponse.
  return {
    ...state<ArticleField>({ message: OUTCOME_MESSAGES[result.data.outcome] }),
    article: {
      version: saved.version,
      status: saved.status,
      values: initialValues(saved, session.role),
    },
  };
}

type Intent =
  | "submit"
  | "back_to_draft"
  | "publish"
  | "unpublish"
  | "delete"
  | "approve"
  | "reject";

type Resource = "articles" | "case-studies";

/** Textes et page d'administration de chaque contenu publiable. */
const RESOURCES: Record<
  Resource,
  {
    listPath: string;
    notFound: string;
    success: Record<
      Exclude<Intent, "delete" | "publish" | "approve" | "reject">,
      string
    >;
    published: string;
    scheduled: string;
  }
> = {
  articles: {
    listPath: LIST_PATH,
    notFound: NOT_FOUND_MESSAGE,
    success: {
      submit: "Article envoyé en relecture.",
      back_to_draft: "Article renvoyé en brouillon.",
      unpublish: "Article dépublié.",
    },
    published: "Article publié.",
    scheduled: "Article programmé.",
  },
  "case-studies": {
    listPath: "/admin/realisations",
    notFound: "Cette étude de cas n'existe plus.",
    success: {
      submit: "Étude de cas envoyée en relecture.",
      back_to_draft: "Étude de cas renvoyée en brouillon.",
      unpublish: "Étude de cas dépubliée.",
    },
    published: "Étude de cas publiée.",
    scheduled: "Étude de cas programmée.",
  },
};

/** Drapeau d'URL lu par la page du contenu (`?revision=…`). */
const REVISION_FLAGS = { approve: "validee", reject: "rejetee" } as const;

const INTENTS: readonly Intent[] = [
  "submit",
  "back_to_draft",
  "publish",
  "unpublish",
  "delete",
  "approve",
  "reject",
];

function isIntent(value: string): value is Intent {
  return (INTENTS as readonly string[]).includes(value);
}

/** Sans champ `resource` : un article (formulaires du plan 2). */
function resourceOf(data: FormData): Resource | null {
  const value = data.get("resource") ?? "articles";
  return value === "articles" || value === "case-studies" ? value : null;
}

type LifecycleBody = { version: number; publishedAt?: string | null };
type LifecycleResult = ApiResult & { data?: unknown };

/** Requete d'une action sur un article : routes typees de `/api/admin/articles`. */
function articleRequest(
  api: ReturnType<typeof adminApi>,
  intent: Intent,
  id: string,
  { version, publishedAt = null }: LifecycleBody,
): Promise<LifecycleResult> {
  const params = { path: { id } };
  const body = { version };
  switch (intent) {
    case "submit":
      return api.POST("/api/admin/articles/{id}/submit-for-review", {
        params,
        body,
      });
    case "back_to_draft":
      return api.POST("/api/admin/articles/{id}/back-to-draft", {
        params,
        body,
      });
    case "publish":
      return api.POST("/api/admin/articles/{id}/publish", {
        params,
        body: { ...body, publishedAt },
      });
    case "unpublish":
      return api.POST("/api/admin/articles/{id}/unpublish", { params, body });
    case "approve":
      return api.POST("/api/admin/articles/{id}/revision/approve", {
        params,
        body,
      });
    case "reject":
      return api.POST("/api/admin/articles/{id}/revision/reject", {
        params,
        body,
      });
    case "delete":
      return api.DELETE("/api/admin/articles/{id}", { params, body });
  }
}

/** Requete d'une action sur une etude de cas : routes miroirs, `/api/admin/case-studies`. */
function caseStudyRequest(
  api: ReturnType<typeof adminApi>,
  intent: Intent,
  id: string,
  { version, publishedAt = null }: LifecycleBody,
): Promise<LifecycleResult> {
  const params = { path: { id } };
  const body = { version };
  switch (intent) {
    case "submit":
      return api.POST("/api/admin/case-studies/{id}/submit-for-review", {
        params,
        body,
      });
    case "back_to_draft":
      return api.POST("/api/admin/case-studies/{id}/back-to-draft", {
        params,
        body,
      });
    case "publish":
      return api.POST("/api/admin/case-studies/{id}/publish", {
        params,
        body: { ...body, publishedAt },
      });
    case "unpublish":
      return api.POST("/api/admin/case-studies/{id}/unpublish", {
        params,
        body,
      });
    case "approve":
      return api.POST("/api/admin/case-studies/{id}/revision/approve", {
        params,
        body,
      });
    case "reject":
      return api.POST("/api/admin/case-studies/{id}/revision/reject", {
        params,
        body,
      });
    case "delete":
      return api.DELETE("/api/admin/case-studies/{id}", { params, body });
  }
}

const LIFECYCLE_FIELDS = ["publishedAt"] as const;

/**
 * Une action de cycle de vie (champ `intent`), toujours avec la version
 * rendue : envoyer en relecture, renvoyer en brouillon, publier (a la date du
 * champ, heure de Paris ; vide : maintenant), depublier, supprimer, valider ou
 * rejeter la revision.
 */
export async function runLifecycle(
  _prev: LifecycleState,
  data: FormData,
): Promise<LifecycleState> {
  const id = text(data, "id");
  const intent = text(data, "intent");
  const resource = resourceOf(data);
  const config = RESOURCES[resource ?? "articles"];
  const { listPath } = config;
  const path = UUID.test(id) ? `${listPath}/${id}` : listPath;
  // Valider ou rejeter se fait depuis la page de revision : on y revient apres le login.
  const isDecision = intent === "approve" || intent === "reject";
  const session = await sessionForAction(
    isDecision && path !== listPath ? `${path}/revision` : path,
  );
  if (
    session === null ||
    resource === null ||
    !UUID.test(id) ||
    !isIntent(intent)
  ) {
    return state({ formError: GENERIC_ERROR });
  }

  let publishedAt: string | null = null;
  if (intent === "publish") {
    const local = text(data, "publishedAt");
    publishedAt = local === "" ? null : toIso(local);
    if (local !== "" && publishedAt === null) {
      return state({ errors: { publishedAt: INVALID_DATE } });
    }
  }

  const api = adminApi(session.token);
  const request = resource === "articles" ? articleRequest : caseStudyRequest;
  const result = await call(
    () => request(api, intent, id, { version: version(data), publishedAt }),
    "runLifecycle",
  );
  if (result === null) {
    return state({ formError: GENERIC_ERROR });
  }
  if (!result.response.ok) {
    return failure(
      result,
      LIFECYCLE_FIELDS,
      path,
      "runLifecycle",
      config.notFound,
    );
  }

  if (intent === "delete") {
    revalidatePath(listPath);
    redirect(`${listPath}?supprime=1`);
  }
  revalidatePath(path);
  if (intent === "approve" || intent === "reject") {
    // Retour au contenu ; le message passe par un drapeau d'URL que la page
    // efface une fois affiche (`ClearFlash`) : pas de nouvel affichage au
    // rechargement.
    revalidatePath(listPath);
    redirect(`${path}?revision=${REVISION_FLAGS[intent]}`);
  }
  if (intent === "publish") {
    const scheduled = (result.data as { scheduled?: boolean } | undefined)
      ?.scheduled;
    return state({ message: scheduled ? config.scheduled : config.published });
  }
  return state({ message: config.success[intent] });
}

/**
 * Televerse une image de couverture (`POST /api/admin/media`). Le controle de
 * taille avant l'envoi evite un aller-retour ; l'API verifie le reste (type
 * reel du fichier).
 */
export async function uploadCover(data: FormData): Promise<CoverUploadResult> {
  const session = await sessionForAction();
  const file = data.get("file");
  if (session === null || !(file instanceof Blob)) {
    return { error: GENERIC_ERROR };
  }
  if (file.size > MAX_COVER_BYTES) {
    return { error: "5 Mo maximum." };
  }

  const body = new FormData();
  body.set("file", file);
  const result = await call(
    () =>
      adminApi(session.token).POST("/api/admin/media", {
        // openapi-fetch transmet un FormData tel quel (multipart, boundary).
        body: body as unknown as { file: string },
      }),
    "uploadCover",
  );
  if (result === null) {
    return { error: GENERIC_ERROR };
  }
  if (result.response.ok && result.data !== undefined) {
    return { media: { id: result.data.id, url: result.data.url } };
  }
  const failed = await failure(
    result,
    [] as const,
    await currentAdminPath(),
    "uploadCover",
  );
  return { error: failed.formError ?? GENERIC_ERROR };
}

/**
 * Apercu du Markdown rendu sur le serveur par le meme composant `<Markdown>`
 * que le blog public (sans HTML brut, URL filtrees). Le client recoit un
 * arbre React deja rendu (RSC) : ni react-markdown ni lowlight ne partent dans
 * le navigateur, et aucun HTML n'est insere avec `dangerouslySetInnerHTML`.
 */
export async function renderPreview(markdown: string): Promise<ReactNode> {
  const session = await sessionForAction();
  if (session === null) {
    return createElement("p", { role: "alert" }, GENERIC_ERROR);
  }
  if (typeof markdown !== "string") {
    return null;
  }
  if (markdown.length > MAX_BODY) {
    return createElement("p", null, "100\u00A0000 caractères maximum.");
  }
  return createElement(Markdown, { source: markdown });
}
