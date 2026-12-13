import Link from "next/link";
import p from "./page.module.css";

/** Contenu de la page introuvable, partage par les deux frontieres not-found. */
export function NotFoundContent() {
  return (
    <main id="contenu" className={p.main}>
      <div className={p.header}>
        <h1 className={p.title}>Page introuvable</h1>
        <p className={p.lead}>Cette adresse ne mène à aucune page du site.</p>
        <ul role="list" className={p.links}>
          <li>
            <Link href="/" className={p.link}>
              Revenir à l&apos;accueil
            </Link>
          </li>
          <li>
            <Link href="/realisations" className={p.link}>
              Voir les réalisations
            </Link>
          </li>
        </ul>
      </div>
    </main>
  );
}
