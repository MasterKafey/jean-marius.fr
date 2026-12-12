import Link from "next/link";
import { notFound } from "next/navigation";
import { LiveChangedWarning } from "@/features/articles/LiveChangedWarning";
import { diffFields } from "@/features/articles/diffContent";
import { fromIso } from "@/features/articles/parisDateTime";
import { RevisionDecision } from "@/features/articles/RevisionDecision";
import { RevisionDiff } from "@/features/articles/RevisionDiff";
import { requireSession } from "@/features/auth/requireSession";
import { decidePageRevision } from "@/features/pages-admin/actions";
import {
  getAdminPage,
  listCaseStudyOptions,
} from "@/features/pages-admin/adminReads";
import { SEO_LABELS } from "@/features/pages-admin/blockLabels";
import { BlocksDiff } from "@/features/pages-admin/BlocksDiff";
import { diffBlocks } from "@/features/pages-admin/diffBlocks";
import { isPageKey } from "@/features/pages-admin/types";
import { formatFrenchDate } from "@/lib/formatFrenchDate";
import styles from "../../../articles/page.module.css";
import revisionStyles from "../../../articles/[id]/revision/page.module.css";

const AUTHORS = {
  agent: "Proposée par l'agent",
  owner: "Proposée par Jean",
} as const;

const SEO_FIELDS = [
  { key: "seoTitle", label: SEO_LABELS.seoTitle, kind: "text" },
  { key: "description", label: SEO_LABELS.description, kind: "text" },
] as const;

/** « le 10 décembre 2026 à 09:30 », heure de Paris. */
function proposedOn(iso: string): string {
  return `le ${formatFrenchDate(iso)} à ${fromIso(iso).slice(11)}`;
}

/**
 * Revision en attente d'une page : qui l'a proposee et quand, le
 * referencement puis les blocs compares au contenu en ligne. Jean valide ou
 * rejette avec la version de cette lecture ; l'agent voit la page en lecture
 * seule.
 */
export default async function PageRevisionPage({
  params,
}: Readonly<{ params: Promise<{ key: string }> }>) {
  const { key } = await params;
  if (!isPageKey(key)) {
    notFound();
  }
  const pagePath = `/admin/pages/${key}`;
  const path = `${pagePath}/revision`;
  const session = await requireSession(path);

  const [page, caseStudies] = await Promise.all([
    getAdminPage(session.token, key),
    listCaseStudyOptions(session.token),
  ]);
  if (page === "not_found") {
    notFound();
  }

  // Sans les noms des etudes de cas, la comparaison montrerait des
  // identifiants : pas de decision sur un affichage incomplet.
  if (page === null || caseStudies === null) {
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

  const revision = page.pendingRevision;
  if (revision === null) {
    return (
      <>
        <h1>Révision en attente</h1>
        <p>Aucune révision en attente.</p>
        <p>
          <Link href={pagePath} className={revisionStyles.back}>
            Retour à la page
          </Link>
        </p>
      </>
    );
  }

  const seoOf = ({ seoTitle, description }: typeof page.content) => ({
    seoTitle,
    description,
  });
  const seo = diffFields(
    seoOf(page.content),
    seoOf(revision.content),
    SEO_FIELDS,
  );
  const caseStudyTitle = (id: string) =>
    caseStudies.find((study) => study.id === id)?.label;

  return (
    <>
      <p>
        <Link href={pagePath} className={revisionStyles.back}>
          {page.label}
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
        liveUpdatedAt={page.updatedAt}
        revisionCreatedAt={revision.createdAt}
      />

      <h2 className={revisionStyles.heading}>Référencement</h2>
      <RevisionDiff fields={seo} idPrefix="diff-seo-" />

      <h2 className={revisionStyles.heading}>Blocs</h2>
      <BlocksDiff
        changes={diffBlocks(
          page.content.blocks,
          revision.content.blocks,
          caseStudyTitle,
        )}
        caseStudies={caseStudies}
      />

      {session.role === "owner" ? (
        <RevisionDecision
          version={page.version}
          action={decidePageRevision}
          fields={{ key }}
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
