import Link from "next/link";
import { notFound } from "next/navigation";
import {
  getAdminArticle,
  getAgentCanPublish,
  listAdminCategories,
} from "@/features/articles/adminReads";
import { ArticleActions } from "@/features/articles/ArticleActions";
import { ArticleForm } from "@/features/articles/ArticleForm";
import { initialValues } from "@/features/articles/formValues";
import { fromIso } from "@/features/articles/parisDateTime";
import { statusLabel } from "@/features/articles/statusLabel";
import { UnsavedChangesProvider } from "@/features/articles/unsavedChanges";
import { requireSession } from "@/features/auth/requireSession";
import { SAVED_MESSAGE } from "@/features/articles/messages";
import styles from "../page.module.css";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export default async function EditArticlePage({
  params,
  searchParams,
}: Readonly<{
  params: Promise<{ id: string }>;
  searchParams: Promise<{ cree?: string | string[] }>;
}>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const path = `/admin/articles/${id}`;
  const session = await requireSession(path);
  const { cree } = await searchParams;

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
          initialMessage={cree === "1" ? SAVED_MESSAGE : undefined}
        />
        <ArticleActions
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
