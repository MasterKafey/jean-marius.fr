import { headingId } from "../BlockLink";
import { Figures } from "../Figures";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";

/**
 * Chiffres cles : rangee de valeurs sous un filet, puis la note de source.
 * Sans titre, la section n'a pas de nom (ce n'est pas un repere).
 */
export function KeyFigures({
  block,
}: Readonly<{ block: BlockOf<"key_figures"> }>) {
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={block.title ? headingId(block.id) : undefined}
    >
      <div className={s.inner}>
        {block.eyebrow || block.title ? (
          <div className={s.head}>
            {block.eyebrow ? (
              <p className={s.eyebrow}>{block.eyebrow}</p>
            ) : null}
            {block.title ? (
              <h2 id={headingId(block.id)} className={s.title}>
                {block.title}
              </h2>
            ) : null}
          </div>
        ) : null}
        <Figures figures={block.items} />
        {block.footnote ? <p className={s.note}>{block.footnote}</p> : null}
      </div>
    </section>
  );
}
