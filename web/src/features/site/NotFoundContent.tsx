import Link from "next/link";
import styles from "./NotFoundContent.module.css";

/** Contenu de la page introuvable, partage par les deux frontieres not-found. */
export function NotFoundContent() {
  return (
    <main id="contenu" className={styles.main}>
      <h1 className={styles.title}>Page introuvable</h1>
      <p>Cette adresse ne mène à aucune page du site.</p>
      <ul role="list" className={styles.links}>
        <li>
          <Link href="/" className={styles.link}>
            Revenir à l&apos;accueil
          </Link>
        </li>
        <li>
          <Link href="/realisations" className={styles.link}>
            Voir les réalisations
          </Link>
        </li>
      </ul>
    </main>
  );
}
