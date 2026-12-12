import Link from "next/link";
import { notFound } from "next/navigation";
import {
  getAdminArticle,
  getAgentCanPublish,
  listAdminCategories,
} from "@/features/articles/adminReads";
import { PublicationActions } from "@/features/articles/PublicationActions";
import { ArticleForm } from "@/features/articles/ArticleForm";
import { initialValues } from "@/features/articles/formValues";
import { fromIso } from "@/features/articles/parisDateTime";
import { statusLabel } from "@/features/articles/statusLabel";
import { UnsavedChangesProvider } from "@/features/articles/unsavedChanges";
import { requireSession } from "@/features/auth/requireSession";
import {
  REVISION_APPROVED_MESSAGE,
  REVISION_REJECTED_MESSAGE,
  SAVED_MESSAGE,
} from "@/features/articles/messages";
import { ClearFlash } from "@/lib/ClearFlash";
import { UUID } from "@/lib/uuid";
import styles from "../page.module.css";

/** Drapeaux d'URL poses apres une action, effaces une fois affiches. */
const FLASH_PARAMS = ["cree", "revision"] as const;

function flashMessage(
  cree: string | string[] | undefined,
  revision: string | string[] | undefined,
): string | undefined {
  if (cree === "1") {
    return SAVED_MESSAGE;
  }
  if (revision === "validee") {
    return REVISION_APPROVED_MESSAGE;
  }
  if (revision === "rejetee") {
    return REVISION_REJECTED_MESSAGE;
  }
  return undefined;
}

export default async function EditArticlePage({
  params,
  searchParams,
}: Readonly<{
  params: Promise<{ id: string }>;
  searchParams: Promise<{
    cree?: string | string[];
    revision?: string | string[];
  }>;
}>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const path = `/admin/articles/${id}`;
  const session = await requireSession(path);
  const { cree, revision } = await searchParams;

  const [article, categories, agentCanPublish] = await Promise.all([
    getAdminArticle(session.token, id),
    listAdminCategories(session.token),
    session.role === "agent"
      ? getAgentCanPublish(session.token)
      : Promise.resolve(true),
  ]);
  if (article === "not_found") {
    notFound();
  }

  // Sans lecture fiable, pas de formulaire : une version perimee ecraserait
  // (ou ferait echouer en 409) le prochain enregistrement.
  if (article === null || categories === null) {
    return (
      <>
        <h1>Article</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire l&apos;article, réessayez.
          </p>
          <a href={path} className={styles.reload}>
            Recharger
          </a>
        </div>
      </>
    );
  }

  return (
    <>
      <p>
        <Link href="/admin/articles">Retour aux articles</Link>
      </p>
      <h1>{article.content.title}</h1>
      <p className={styles.badges}>
        <span className={styles.badge} data-status={article.status}>
          {statusLabel(article.status, article.scheduled)}
        </span>
        {article.pendingRevision ? (
          <span className={styles.revision}>Révision en attente</span>
        ) : null}
      </p>
      {article.pendingRevision ? (
        <div className={styles.banner}>
          <p className={styles.bannerText}>Une révision est en attente</p>
          <Link href={`${path}/revision`} className={styles.bannerLink}>
            Voir la révision
          </Link>
        </div>
      ) : null}
      <ClearFlash params={FLASH_PARAMS} />
      <UnsavedChangesProvider>
        <ArticleForm
          article={{
            id: article.id,
            version: article.version,
            status: article.status,
          }}
          role={session.role}
          categories={categories}
          initial={initialValues(article, session.role)}
          initialMessage={flashMessage(cree, revision)}
          pendingRevision={article.pendingRevision !== null}
        />
        <PublicationActions
          resource="articles"
          id={article.id}
          version={article.version}
          status={article.status}
          role={session.role}
          agentCanPublish={agentCanPublish}
          publishedAt={fromIso(article.publishedAt)}
        />
      </UnsavedChangesProvider>
    </>
  );
}
