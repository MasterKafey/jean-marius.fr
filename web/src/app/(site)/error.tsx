"use client";

import styles from "./error.module.css";

/**
 * Page du site indisponible (API injoignable pour `/offre`, `/a-propos`…).
 * Rendue dans le gabarit du site : en-tete et pied de page restent en place.
 */
export default function SiteError({
  retry,
}: Readonly<{ error: Error & { digest?: string }; retry: () => void }>) {
  return (
    <main id="contenu" className={styles.main}>
      <h1>Page indisponible</h1>
      <p role="alert">Cette page est momentanément indisponible.</p>
      <button type="button" className={styles.retry} onClick={() => retry()}>
        Réessayer
      </button>
    </main>
  );
}
