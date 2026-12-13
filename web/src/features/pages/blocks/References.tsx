import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";

/**
 * Missions passees, en grille sans cadre (un filet au-dessus de chacune) ; le
 * lien vers l'etude de cas n'apparait que si elle est visible.
 */
export function References({
  block,
}: Readonly<{ block: BlockOf<"references"> }>) {
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={headingId(block.id)}
    >
      <div className={s.inner}>
        <h2 id={headingId(block.id)} className={s.title}>
          {block.title}
        </h2>
        <ul role="list" className={s.grid2}>
          {block.items.map((item, index) => (
            <li key={index} className={s.entry}>
              {item.period ? <p className={s.meta}>{item.period}</p> : null}
              <h3 className={s.itemTitle}>{item.title}</h3>
              <p className={s.muted}>{item.text}</p>
              {item.caseStudySlug ? (
                <p className={s.muted}>
                  <a
                    className={s.textLink}
                    href={`/realisations/${encodeURIComponent(item.caseStudySlug)}`}
                  >
                    Lire l&apos;étude de cas
                    <span className="visually-hidden"> : {item.title}</span>
                  </a>
                </p>
              ) : null}
            </li>
          ))}
        </ul>
        {block.footnote ? <p className={s.note}>{block.footnote}</p> : null}
      </div>
    </section>
  );
}
