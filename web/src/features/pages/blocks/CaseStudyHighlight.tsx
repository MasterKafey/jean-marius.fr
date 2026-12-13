import { safeImageUrl } from "@/features/blog/markdownUrls";
import { BlockLink, headingId } from "../BlockLink";
import { Figures } from "../Figures";
import { formatLongDate } from "../formatFigure";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./CaseStudyHighlight.module.css";

/**
 * Etude de cas mise en avant. Texte dans l'ordre : sur-titre, titre,
 * introduction, chiffres, liste des controles, citation, liens. Avec une
 * couverture, elle se place a cote du texte a partir de 64rem (sous le texte
 * sur mobile) ; sans couverture, une seule colonne.
 */
export function CaseStudyHighlight({
  block,
}: Readonly<{ block: BlockOf<"case_study_highlight"> }>) {
  const { caseStudy } = block;
  const cover = caseStudy.cover ? safeImageUrl(caseStudy.cover.url) : "";
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={headingId(block.id)}
    >
      <div
        className={`${s.inner} ${styles.content}${cover ? ` ${styles.withCover}` : ""}`}
      >
        <div className={styles.text}>
          <div className={s.head}>
            {block.eyebrow ? (
              <p className={s.eyebrow}>{block.eyebrow}</p>
            ) : null}
            <h2 id={headingId(block.id)} className={s.title}>
              {block.title ?? caseStudy.title}
            </h2>
            {block.intro ? (
              <Prose source={block.intro} />
            ) : (
              <p className={s.muted}>{caseStudy.summary}</p>
            )}
          </div>

          {caseStudy.figures.length > 0 ? (
            <div className={styles.figures}>
              <Figures figures={caseStudy.figures} />
              {caseStudy.asOf ? (
                <p className={s.note}>
                  Chiffres au {formatLongDate(caseStudy.asOf)}.
                </p>
              ) : null}
            </div>
          ) : null}

          {block.checklist ? (
            // Nom explicite : tous les outils ne nomment pas la figure par sa legende.
            <figure
              className={styles.checklist}
              aria-labelledby={`controles-${block.id}`}
            >
              <figcaption id={`controles-${block.id}`} className={s.itemTitle}>
                {block.checklist.title}
              </figcaption>
              <ol role="list" className={s.rows}>
                {block.checklist.items.map((item, index) => (
                  <li key={index}>
                    <span aria-hidden="true" className={s.number}>
                      {String(index + 1).padStart(2, "0")}
                    </span>
                    <span className={s.rowContent}>{item}</span>
                  </li>
                ))}
              </ol>
              {block.checklist.footnote ? (
                <p className={s.note}>{block.checklist.footnote}</p>
              ) : null}
            </figure>
          ) : null}

          {block.quote ? (
            <blockquote className={styles.quote}>
              <p>{block.quote}</p>
            </blockquote>
          ) : null}

          <div className={s.actions}>
            <a
              className={s.textLink}
              href={`/realisations/${encodeURIComponent(caseStudy.slug)}`}
            >
              Lire l&apos;étude de cas
            </a>
            {block.links.map((link, index) => (
              <BlockLink key={index} href={link.href} className={s.textLink}>
                {link.label}
              </BlockLink>
            ))}
          </div>
        </div>

        {cover && caseStudy.cover ? (
          // Le public ne fournit pas width/height : l'image prend la largeur de sa colonne.
          // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
          <img
            className={styles.cover}
            src={cover}
            alt={caseStudy.cover.alt}
            loading="lazy"
          />
        ) : null}
      </div>
    </section>
  );
}
