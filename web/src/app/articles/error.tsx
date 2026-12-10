"use client";

import styles from "./error.module.css";

export default function ArticlesError({
  reset,
}: Readonly<{ error: Error & { digest?: string }; reset: () => void }>) {
  return (
    <main className={styles.main}>
      <p role="alert">Les articles sont momentanément indisponibles.</p>
      <button type="button" className={styles.retry} onClick={() => reset()}>
        Réessayer
      </button>
    </main>
  );
}
