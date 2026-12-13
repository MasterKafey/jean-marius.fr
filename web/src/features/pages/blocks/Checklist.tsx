import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";

/**
 * Liste de points en lignes separees par des filets, numerotees « 01 »,
 * « 02 »… (repere visuel : la liste ordonnee porte deja l'ordre). A partir de
 * 64rem, titre a gauche et liste a droite.
 */
export function Checklist({
  block,
}: Readonly<{ block: BlockOf<"checklist"> }>) {
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={headingId(block.id)}
    >
      <div className={`${s.inner} ${s.split}`}>
        <div className={s.head}>
          <h2 id={headingId(block.id)} className={s.title}>
            {block.title}
          </h2>
        </div>
        <div className={s.body}>
          <ol role="list" className={s.rows}>
            {block.items.map((item, index) => (
              <li key={index}>
                <span aria-hidden="true" className={s.number}>
                  {String(index + 1).padStart(2, "0")}
                </span>
                <span className={s.rowContent}>{item}</span>
              </li>
            ))}
          </ol>
          {block.footnote ? <p className={s.note}>{block.footnote}</p> : null}
        </div>
      </div>
    </section>
  );
}
