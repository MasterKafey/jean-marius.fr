import Link from "next/link";
import { notFound } from "next/navigation";
import { LiveChangedWarning } from "@/features/articles/LiveChangedWarning";
import { renderPreview } from "@/features/articles/actions";
import { fromIso } from "@/features/articles/parisDateTime";
import { RevisionDecision } from "@/features/articles/RevisionDecision";
import { RevisionDiff } from "@/features/articles/RevisionDiff";
import { requireSession } from "@/features/auth/requireSession";
import { getAdminCaseStudy } from "@/features/portfolio-admin/adminReads";
import { diffCaseStudy } from "@/features/portfolio-admin/fields";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import { UUID } from "@/lib/uuid";
// Apercu rendu par l'action serveur : ses styles doivent etre charges par la page.
import "@/features/blog/Markdown.module.css";
import styles from "../../../articles/page.module.css";
import revisionStyles from "../../../articles/[id]/revision/page.module.css";

const AUTHORS = {
  agent: "Proposée par l'agent",
  owner: "Proposée par Jean",
} as const;

/** « le 10 décembre 2026 à 09:30 », heure de Paris. */
function proposedOn(iso: string): string {
  return `le ${formatFrenchDate(iso)} à ${fromIso(iso).slice(11)}`;
}

/**
 * Revision en attente d'une etude de cas publiee, rendue comme celle d'un
 * article : qui l'a proposee et quand, la comparaison champ par champ (les
 * libelles du formulaire de l'etude) et l'apercu du corps. Jean valide ou
 * rejette avec la version de cette lecture ; l'agent la voit en lecture seule.
 */
export default async function CaseStudyRevisionPage({
  params,
}: Readonly<{ params: Promise<{ id: string }> }>) {
  const { id } = await params;
  if (!UUID.test(id)) {
    notFound();
  }
  const caseStudyPath = `/admin/realisations/${id}`;
  const path = `${caseStudyPath}/revision`;
  const session = await requireSession(path);

  const caseStudy = await getAdminCaseStudy(session.token, id);
  if (caseStudy === "not_found") {
    notFound();
  }

  if (caseStudy === null) {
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

  const revision = caseStudy.pendingRevision;
  if (revision === null) {
    return (
      <>
        <h1>Révision en attente</h1>
        <p>Aucune révision en attente.</p>
        <p>
          <Link href={caseStudyPath} className={revisionStyles.back}>
            Retour à l&apos;étude de cas
          </Link>
        </p>
      </>
    );
  }

  const preview = await renderPreview(revision.content.body);

  return (
    <>
      <p>
        <Link href={caseStudyPath} className={revisionStyles.back}>
          {caseStudy.content.title}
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
        liveUpdatedAt={caseStudy.updatedAt}
        revisionCreatedAt={revision.createdAt}
      />

      <h2 className={revisionStyles.heading}>Modifications proposées</h2>
      <RevisionDiff
        fields={diffCaseStudy(caseStudy.content, revision.content)}
      />

      <details className={revisionStyles.preview}>
        <summary className={revisionStyles.summary}>
          Aperçu de la révision
        </summary>
        <article
          aria-label="Aperçu de la révision"
          className={revisionStyles.rendered}
        >
          {preview}
        </article>
      </details>

      {session.role === "owner" ? (
        <RevisionDecision
          version={caseStudy.version}
          fields={{ id: caseStudy.id, resource: "case-studies" }}
          reloadHref={path}
        />
      ) : (
        <p className={revisionStyles.note}>
          Seul Jean peut valider ou rejeter cette révision.
        </p>
      )}
    </>
  );
}
