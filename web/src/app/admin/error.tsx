"use client";

import styles from "./error.module.css";

export default function AdminError({
  reset,
}: Readonly<{ error: Error & { digest?: string }; reset: () => void }>) {
  return (
    <div role="alert" className={styles.error}>
      <h1 className={styles.title}>Erreur serveur, réessayez.</h1>
      <button type="button" className={styles.retry} onClick={() => reset()}>
        Réessayer
      </button>
    </div>
  );
}
