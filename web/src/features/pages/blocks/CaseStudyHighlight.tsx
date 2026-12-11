import { BlockLink, headingId } from "../BlockLink";
import { formatFigure, formatLongDate } from "../formatFigure";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./CaseStudyHighlight.module.css";

/**
 * Section « preuve » : etude de cas mise en avant. Sur mobile, dans l'ordre :
 * titre, introduction, chiffres, liste des controles, citation, liens. A partir
 * de 64rem, deux colonnes : tout a gauche, la liste collante a droite. La
 * colonne de gauche est en `display: contents` sur mobile, ce qui permet de
 * glisser la liste entre les chiffres et la citation sans dupliquer le DOM.
 */
export function CaseStudyHighlight({
  block,
}: Readonly<{ block: BlockOf<"case_study_highlight"> }>) {
  const { caseStudy } = block;
  return (
    <section
      id={block.id}
      className={styles.section}
      aria-labelledby={headingId(block.id)}
    >
      <div className={styles.inner}>
        <div className={styles.main}>
          <div className={styles.head}>
            {block.eyebrow ? (
              <p className={s.eyebrow}>{block.eyebrow}</p>
            ) : null}
            <h2 id={headingId(block.id)} className={s.title}>
              {block.title ?? caseStudy.title}
            </h2>
            {block.intro ? (
              <Prose source={block.intro} className={styles.intro} />
            ) : (
              <p className={`${s.muted} ${styles.intro}`}>
                {caseStudy.summary}
              </p>
            )}
          </div>

          {caseStudy.figures.length > 0 ? (
            <div className={styles.figuresArea}>
              <dl className={styles.figures}>
                {caseStudy.figures.map((figure, index) => (
                  <div key={index} className={styles.figure}>
                    <dt>{figure.label}</dt>
                    <dd>{formatFigure(figure)}</dd>
                  </div>
                ))}
              </dl>
              {caseStudy.asOf ? (
                <p className={styles.asOf}>
                  Chiffres au {formatLongDate(caseStudy.asOf)}.
                </p>
              ) : null}
            </div>
          ) : null}

          {block.quote ? (
            <blockquote className={styles.quote}>
              <p>{block.quote}</p>
            </blockquote>
          ) : null}

          <div className={`${s.actions} ${styles.links}`}>
            <a
              className={s.button}
              href={`/realisations/${encodeURIComponent(caseStudy.slug)}`}
            >
              Lire l&apos;étude de cas
            </a>
            {block.links.map((link, index) => (
              <BlockLink key={index} href={link.href} className={s.textLink}>
                {link.label}
                <span aria-hidden="true">&nbsp;→</span>
              </BlockLink>
            ))}
          </div>
        </div>

        {block.checklist ? (
          <div className={styles.aside}>
            {/* Nom explicite : tous les outils ne nomment pas la figure par sa legende. */}
            <figure
              className={styles.panel}
              aria-labelledby={`controles-${block.id}`}
            >
              <figcaption
                id={`controles-${block.id}`}
                className={styles.panelTitle}
              >
                {block.checklist.title}
              </figcaption>
              <ul role="list" className={styles.panelList}>
                {block.checklist.items.map((item, index) => (
                  <li key={index}>
                    <span aria-hidden="true" className={styles.check}>
                      ✓
                    </span>
                    <span className={styles.item}>{item}</span>
                  </li>
                ))}
              </ul>
              {block.checklist.footnote ? (
                <p className={styles.panelFootnote}>
                  {block.checklist.footnote}
                </p>
              ) : null}
            </figure>
          </div>
        ) : null}
      </div>
    </section>
  );
}
