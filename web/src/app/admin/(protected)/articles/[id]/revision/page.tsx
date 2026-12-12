import Link from "next/link";
import { notFound } from "next/navigation";
import { LiveChangedWarning } from "@/features/articles/LiveChangedWarning";
import { renderPreview } from "@/features/articles/actions";
import {
  getAdminArticle,
  listAdminCategories,
} from "@/features/articles/adminReads";
import { diffContent } from "@/features/articles/diffContent";
import { fromIso } from "@/features/articles/parisDateTime";
import { RevisionDecision } from "@/features/articles/RevisionDecision";
import { RevisionDiff } from "@/features/articles/RevisionDiff";
import { requireSession } from "@/features/auth/requireSession";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import { UUID } from "@/lib/uuid";
// Apercu rendu par l'action serveur : ses styles doivent etre charges par la page.
import "@/features/blog/Markdown.module.css";
import styles from "../../page.module.css";
import revisionStyles from "./page.module.css";

const AUTHORS = {
  agent: "Proposée par l'agent",
  owner: "Proposée par Jean",
} as const;

/** « le 10 décembre 2026 à 09:30 », heure de Paris. */
function proposedOn(iso: string): string {
  return `le ${formatFrenchDate(iso)} à ${fromIso(iso).slice(11)}`;
}

/**
 * Revision en attente d'un article publie : qui l'a proposee et quand, puis la
 * comparaison champ par champ avec le contenu en ligne. Jean valide ou rejette
 * avec la version de cette lecture ; l'agent voit la page en lecture seule.
 */
export default async function RevisionPage({
  params,
}: Readonly<{ params: Promise<{ id: string }> }>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const articlePath = `/admin/articles/${id}`;
  const path = `${articlePath}/revision`;
  const session = await requireSession(path);

  const [article, categories] = await Promise.all([
    getAdminArticle(session.token, id),
    listAdminCategories(session.token),
  ]);
  if (article === "not_found") {
    notFound();
  }

  // Sans les noms de categorie, la comparaison montrerait des identifiants :
  // pas de decision sur un affichage incomplet.
  if (article === null || categories === null) {
    return (
      <>
        <h1>Révision en attente</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire la révision, réessayez.
          </p>
          <a href={path} className={styles.reload}>
            Recharger
          </a>
        </div>
      </>
    );
  }

  const revision = article.pendingRevision;
  if (revision === null) {
    return (
      <>
        <h1>Révision en attente</h1>
        <p>Aucune révision en attente.</p>
        <p>
          <Link href={articlePath} className={revisionStyles.back}>
            Retour à l&apos;article
          </Link>
        </p>
      </>
    );
  }

  const preview = await renderPreview(revision.content.body);

  return (
    <>
      <p>
        <Link href={articlePath} className={revisionStyles.back}>
          {article.content.title}
        </Link>
      </p>
      <h1>Révision en attente</h1>
      <p className={revisionStyles.meta}>
        {AUTHORS[revision.authorRole]}{" "}
        <time dateTime={revision.createdAt}>
          {proposedOn(revision.createdAt)}
        </time>
      </p>
      <LiveChangedWarning
        liveUpdatedAt={article.updatedAt}
        revisionCreatedAt={revision.createdAt}
      />

      <h2 className={revisionStyles.heading}>Modifications proposées</h2>
      <RevisionDiff
        fields={diffContent(article.content, revision.content, categories)}
      />

      <details className={revisionStyles.preview}>
        <summary className={revisionStyles.summary}>
          Aperçu de la révision
        </summary>
        {/* Contenu autonome : ses titres (deja decales d'un niveau par
            <Markdown>) restent dans cet article, hors du plan de la page. */}
        <article
          aria-label="Aperçu de la révision"
          className={revisionStyles.rendered}
        >
          {preview}
        </article>
      </details>

      {session.role === "owner" ? (
        <RevisionDecision id={article.id} version={article.version} />
      ) : (
        <p className={revisionStyles.note}>
          Seul Jean peut valider ou rejeter cette révision.
        </p>
      )}
    </>
  );
}
