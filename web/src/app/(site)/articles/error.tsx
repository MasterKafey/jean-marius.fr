"use client";

import s from "@/features/pages/blocks/section.module.css";
import p from "@/features/site/page.module.css";

export default function ArticlesError({
  retry,
}: Readonly<{ error: Error & { digest?: string }; retry: () => void }>) {
  return (
    <main id="contenu" className={p.main}>
      <div className={p.header}>
        <h1 className={p.title}>Articles indisponibles</h1>
        <p role="alert" className={p.lead}>
          Les articles sont momentanément indisponibles.
        </p>
        <button
          type="button"
          className={`${s.button} ${p.buttonReset}`}
          onClick={() => retry()}
        >
          Réessayer
        </button>
      </div>
    </main>
  );
}
