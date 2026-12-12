import Link from "next/link";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminPage,
  listCaseStudyOptions,
} from "@/features/pages-admin/adminReads";
import { BlockEditor } from "@/features/pages-admin/BlockEditor";
import {
  editableContent,
  REVISION_APPROVED_MESSAGE,
  REVISION_REJECTED_MESSAGE,
} from "@/features/pages-admin/messages";
import { isPageKey } from "@/features/pages-admin/types";
import { ClearFlash } from "@/lib/ClearFlash";
import styles from "../../articles/page.module.css";

const FLASH_PARAMS = ["revision"] as const;

function flashMessage(
  revision: string | string[] | undefined,
): string | undefined {
  if (revision === "validee") {
    return REVISION_APPROVED_MESSAGE;
  }
  if (revision === "rejetee") {
    return REVISION_REJECTED_MESSAGE;
  }
  return undefined;
}

/**
 * Editeur d'une page fixe : referencement et blocs. L'agent edite la
 * revision en attente (ses enregistrements deviennent une revision) ; Jean
 * edite le contenu en ligne.
 */
export default async function EditPagePage({
  params,
  searchParams,
}: Readonly<{
  params: Promise<{ key: string }>;
  searchParams: Promise<{ revision?: string | string[] }>;
}>) {
  const { key } = await params;
  if (!isPageKey(key)) {
    notFound();
  }
  const path = `/admin/pages/${key}`;
  const session = await requireSession(path);
  const { revision } = await searchParams;

  const [page, caseStudies] = await Promise.all([
    getAdminPage(session.token, key),
    listCaseStudyOptions(session.token),
  ]);
  if (page === "not_found") {
    notFound();
  }

  // Sans lecture fiable, pas de formulaire : une version perimee ferait
  // echouer (409) le prochain enregistrement, et sans les etudes de cas les
  // listes « Étude de cas » seraient vides.
  if (page === null || caseStudies === null) {
    return (
      <>
        <h1>Page</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.alertText}>
            Impossible de lire la page, réessayez.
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
        <Link href="/admin/pages">Retour aux pages</Link>
      </p>
      <h1>{page.label}</h1>
      {page.pendingRevision ? (
        <div className={styles.banner}>
          <p className={styles.bannerText}>Une révision est en attente</p>
          <Link href={`${path}/revision`} className={styles.bannerLink}>
            Voir la révision
          </Link>
        </div>
      ) : null}
      <ClearFlash params={FLASH_PARAMS} />
      <BlockEditor
        pageKey={key}
        version={page.version}
        content={editableContent(page, session.role)}
        role={session.role}
        caseStudies={caseStudies}
        initialMessage={flashMessage(revision)}
        pendingRevision={page.pendingRevision !== null}
      />
    </>
  );
}
