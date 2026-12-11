"use client";

import styles from "./error.module.css";

export default function ArticlesError({
  retry,
}: Readonly<{ error: Error & { digest?: string }; retry: () => void }>) {
  return (
    <main id="contenu" className={styles.main}>
      <h1>Articles indisponibles</h1>
      <p role="alert">Les articles sont momentanément indisponibles.</p>
      <button type="button" className={styles.retry} onClick={() => retry()}>
        Réessayer
      </button>
    </main>
  );
}
