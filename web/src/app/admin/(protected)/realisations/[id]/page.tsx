import Link from "next/link";
import { notFound } from "next/navigation";
import { getAgentCanPublish } from "@/features/articles/adminReads";
import {
  REVISION_APPROVED_MESSAGE,
  REVISION_REJECTED_MESSAGE,
} from "@/features/articles/messages";
import { fromIso } from "@/features/articles/parisDateTime";
import { PublicationActions } from "@/features/articles/PublicationActions";
import { statusLabel } from "@/features/articles/statusLabel";
import { UnsavedChangesProvider } from "@/features/articles/unsavedChanges";
import { requireSession } from "@/features/auth/requireSession";
import { getAdminCaseStudy } from "@/features/portfolio-admin/adminReads";
import { CaseStudyForm } from "@/features/portfolio-admin/CaseStudyForm";
import { caseStudyValues } from "@/features/portfolio-admin/fields";
import { CASE_STUDY_SAVED_MESSAGE } from "@/features/portfolio-admin/messages";
import { ClearFlash } from "@/lib/ClearFlash";
import { UUID } from "@/lib/uuid";
import styles from "../../articles/page.module.css";

/** Drapeaux d'URL poses apres une action, effaces une fois affiches. */
const FLASH_PARAMS = ["cree", "revision"] as const;

function flashMessage(
  cree: string | string[] | undefined,
  revision: string | string[] | undefined,
): string | undefined {
  if (cree === "1") {
    return CASE_STUDY_SAVED_MESSAGE;
  }
  if (revision === "validee") {
    return REVISION_APPROVED_MESSAGE;
  }
  if (revision === "rejetee") {
    return REVISION_REJECTED_MESSAGE;
  }
  return undefined;
}

/** Edition d'une etude de cas et ses actions de publication, comme un article. */
export default async function EditCaseStudyPage({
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
  const path = `/admin/realisations/${id}`;
  const session = await requireSession(path);
  const { cree, revision } = await searchParams;

  const [caseStudy, agentCanPublish] = await Promise.all([
    getAdminCaseStudy(session.token, id),
    session.role === "agent"
      ? getAgentCanPublish(session.token)
      : Promise.resolve(true),
  ]);
  if (caseStudy === "not_found") {
    notFound();
  }

  // Sans lecture fiable, pas de formulaire : une version perimee ecraserait
  // (ou ferait echouer en 409) le prochain enregistrement.
  if (caseStudy === null) {
    return (
      <>
        <h1>Étude de cas</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire l&apos;étude de cas, réessayez.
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
        <Link href="/admin/realisations">Retour aux réalisations</Link>
      </p>
      <h1>{caseStudy.content.title}</h1>
      <p className={styles.badges}>
        <span className={styles.badge} data-status={caseStudy.status}>
          {statusLabel(caseStudy.status, caseStudy.scheduled)}
        </span>
        {caseStudy.pendingRevision ? (
          <span className={styles.revision}>Révision en attente</span>
        ) : null}
      </p>
      {caseStudy.pendingRevision ? (
        <div className={styles.banner}>
          <p className={styles.bannerText}>Une révision est en attente</p>
          <Link href={`${path}/revision`} className={styles.bannerLink}>
            Voir la révision
          </Link>
        </div>
      ) : null}
      <ClearFlash params={FLASH_PARAMS} />
      <UnsavedChangesProvider>
        <CaseStudyForm
          caseStudy={{
            id: caseStudy.id,
            version: caseStudy.version,
            status: caseStudy.status,
          }}
          role={session.role}
          initial={caseStudyValues(caseStudy, session.role)}
          initialMessage={flashMessage(cree, revision)}
          pendingRevision={caseStudy.pendingRevision !== null}
        />
        <PublicationActions
          resource="case-studies"
          id={caseStudy.id}
          version={caseStudy.version}
          status={caseStudy.status}
          role={session.role}
          agentCanPublish={agentCanPublish}
          publishedAt={fromIso(caseStudy.publishedAt)}
        />
      </UnsavedChangesProvider>
    </>
  );
}
