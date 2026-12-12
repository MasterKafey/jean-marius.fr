import Link from "next/link";
import { safeImageUrl } from "@/features/blog/markdownUrls";
import type { CaseStudySummary } from "./getCaseStudies";
import styles from "./CaseStudyCard.module.css";

/** Carte de la liste : un seul lien, le titre, vers le detail. */
export function CaseStudyCard({
  caseStudy,
}: Readonly<{ caseStudy: CaseStudySummary }>) {
  const meta = [caseStudy.client, caseStudy.period].filter(Boolean).join(" · ");
  const cover = caseStudy.cover ? safeImageUrl(caseStudy.cover.url) : "";
  return (
    <article className={styles.card}>
      {cover ? (
        // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
        <img
          className={styles.cover}
          src={cover}
          alt={caseStudy.cover?.alt}
          loading="lazy"
        />
      ) : null}
      <div className={styles.body}>
        {meta ? <p className={styles.meta}>{meta}</p> : null}
        <h2 className={styles.title}>
          <Link href={`/realisations/${encodeURIComponent(caseStudy.slug)}`}>
            {caseStudy.title}
          </Link>
        </h2>
        <p className={styles.summary}>{caseStudy.summary}</p>
        {caseStudy.stack.length > 0 ? (
          <ul className={styles.stack} aria-label="Technologies">
            {caseStudy.stack.map((item, index) => (
              <li key={index}>{item}</li>
            ))}
          </ul>
        ) : null}
      </div>
    </article>
  );
}
