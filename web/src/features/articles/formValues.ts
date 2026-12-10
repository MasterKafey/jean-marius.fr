import type { components } from "@/lib/api/schema";
import type { Role } from "./lifecycle";

type ArticleAdminView = components["schemas"]["ArticleAdminView"];
type ContentView = components["schemas"]["ArticleContentView"];

export type ArticleFormValues = {
  title: string;
  seoTitle: string;
  slug: string;
  description: string;
  categoryId: string;
  coverMediaId: string;
  coverUrl: string;
  coverAlt: string;
  body: string;
};

export const EMPTY_VALUES: ArticleFormValues = {
  title: "",
  seoTitle: "",
  slug: "",
  description: "",
  categoryId: "",
  coverMediaId: "",
  coverUrl: "",
  coverAlt: "",
  body: "",
};

function fromContent(content: ContentView): ArticleFormValues {
  return {
    title: content.title,
    seoTitle: content.seoTitle ?? "",
    slug: content.slug,
    description: content.description,
    categoryId: content.categoryId ?? "",
    coverMediaId: content.coverMediaId ?? "",
    coverUrl: content.coverUrl ?? "",
    coverAlt: content.coverAlt ?? "",
    body: content.body,
  };
}

/**
 * Contenu a pre-remplir. Sur un article publie, la modification de l'agent
 * s'applique a la revision en attente (l'API part de celle-ci) : l'agent edite
 * donc la revision. Jean edite le contenu en ligne ; s'il coche « Proposer
 * comme revision », son contenu complet remplace la revision.
 */
export function initialValues(
  article: ArticleAdminView,
  role: Role,
): ArticleFormValues {
  const editsRevision =
    role === "agent" &&
    article.status === "published" &&
    article.pendingRevision !== null;
  return fromContent(
    editsRevision && article.pendingRevision
      ? article.pendingRevision.content
      : article.content,
  );
}
