"use client";

import s from "@/features/pages/blocks/section.module.css";
import p from "@/features/site/page.module.css";

/**
 * Page du site indisponible (API injoignable pour `/offre`, `/a-propos`…).
 * Rendue dans le gabarit du site : en-tete et pied de page restent en place.
 */
export default function SiteError({
  retry,
}: Readonly<{ error: Error & { digest?: string }; retry: () => void }>) {
  return (
    <main id="contenu" className={p.main}>
      <div className={p.header}>
        <h1 className={p.title}>Page indisponible</h1>
        <p role="alert" className={p.lead}>
          Cette page est momentanément indisponible.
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
