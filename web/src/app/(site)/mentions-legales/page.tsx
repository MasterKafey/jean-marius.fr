import type { Metadata } from "next";
import {
  PAGE_LABELS,
  pageMetadata,
  renderBlockPage,
  requirePage,
} from "@/features/pages/sitePage";
import p from "@/features/site/page.module.css";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("mentions-legales");
}

/**
 * Mentions legales saisies par Jean dans l'admin (jamais committees). Sans
 * API, `(site)/error.tsx` : on n'affiche pas de texte legal de secours.
 */
export default async function LegalNoticePage() {
  const page = await requirePage("mentions-legales");
  if (page.blocks.length > 0) {
    return renderBlockPage("mentions-legales", page);
  }
  return (
    <main id="contenu" className={p.main}>
      <div className={p.header}>
        <h1 className={p.title}>{PAGE_LABELS["mentions-legales"]}</h1>
        <p className={p.lead}>
          Les mentions légales sont en cours de rédaction.
        </p>
      </div>
    </main>
  );
}
