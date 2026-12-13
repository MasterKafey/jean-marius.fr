import type { Metadata } from "next";
import { BlockList } from "@/features/pages/BlockList";
import s from "@/features/pages/blocks/section.module.css";
import {
  PAGE_LABELS,
  availabilityFor,
  pageMetadata,
  requirePage,
} from "@/features/pages/sitePage";
import { CaseStudyCard } from "@/features/portfolio/CaseStudyCard";
import { getCaseStudies } from "@/features/portfolio/getCaseStudies";
import p from "@/features/site/page.module.css";
import styles from "./page.module.css";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("realisations");
}

export default async function RealisationsPage() {
  const page = await requirePage("realisations");
  // Etudes de cas et disponibilite (signature, appel a l'action) en parallele :
  // deux lectures independantes, chacune bornee a 2 s.
  const [caseStudies, availability] = await Promise.all([
    getCaseStudies(),
    availabilityFor(page),
  ]);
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
        <BlockList
          blocks={page.blocks}
          label={label}
          availability={availability}
        />
      ) : (
        <div className={p.main}>
          <h1 className={p.title}>{label}</h1>
        </div>
      )}
      <section className={s.section} aria-label="Études de cas">
        <div className={s.inner}>
          {caseStudies.length === 0 ? (
            <p className={p.muted}>Les études de cas arrivent bientôt.</p>
          ) : (
            <ul className={styles.grid}>
              {caseStudies.map((caseStudy) => (
                <li key={caseStudy.slug}>
                  <CaseStudyCard caseStudy={caseStudy} />
                </li>
              ))}
            </ul>
          )}
        </div>
      </section>
    </main>
  );
}
