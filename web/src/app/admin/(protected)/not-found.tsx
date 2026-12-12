import Link from "next/link";
import revisionStyles from "./articles/[id]/revision/page.module.css";

/**
 * notFound() dans l'admin : rendu dans le layout protégé, qui pose déjà
 * l'en-tête de l'admin et `<main id="contenu">`. Ni `<main>`, ni gabarit du
 * site public ici.
 */
export default function AdminNotFound() {
  return (
    <>
      <h1>Page introuvable</h1>
      <p>Ce contenu n&apos;existe pas ou a été supprimé.</p>
      <p>
        <Link href="/admin" className={revisionStyles.back}>
          Retour à l&apos;administration
        </Link>
      </p>
    </>
  );
}
