import type { Metadata } from "next";
import { BlockList } from "@/features/pages/BlockList";
import {
  PAGE_LABELS,
  pageMetadata,
  requirePage,
} from "@/features/pages/sitePage";
import { CaseStudyCard } from "@/features/portfolio/CaseStudyCard";
import { getCaseStudies } from "@/features/portfolio/getCaseStudies";
import styles from "./page.module.css";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("realisations");
}

export default async function RealisationsPage() {
  const page = await requirePage("realisations");
  const caseStudies = await getCaseStudies();
  if (caseStudies === null) {
    // Meme principe que les pages en blocs : `(site)/error.tsx` prend le relais.
    throw new Error("Case studies unavailable: the API did not answer.");
  }
  const label = PAGE_LABELS.realisations;
  // Sans bloc, la page n'a pas de h1 : le titre visible vient d'ici. Avec des
  // blocs, `BlockList` fournit le h1 (accroche, ou libelle masque).
  const hasBlocks = page.blocks.length > 0;
  return (
    <main id="contenu">
      {hasBlocks ? (
        <BlockList blocks={page.blocks} label={label} />
      ) : (
        <h1 className={styles.title}>{label}</h1>
      )}
      <section className={styles.list} aria-label="Études de cas">
        {caseStudies.length === 0 ? (
          <p className={styles.empty}>Les études de cas arrivent bientôt.</p>
        ) : (
          <ul className={styles.grid}>
            {caseStudies.map((caseStudy) => (
              <li key={caseStudy.slug}>
                <CaseStudyCard caseStudy={caseStudy} />
              </li>
            ))}
          </ul>
        )}
      </section>
    </main>
  );
}
