import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";
import styles from "./Checklist.module.css";

/** Liste de points cochés ; la coche est decorative, le texte porte le sens. */
export function Checklist({
  block,
}: Readonly<{ block: BlockOf<"checklist"> }>) {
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
        <ul role="list" className={`${s.card} ${styles.list}`}>
          {block.items.map((item, index) => (
            <li key={index}>
              <span aria-hidden="true" className={styles.check}>
                ✓
              </span>
              <span className={styles.item}>{item}</span>
            </li>
          ))}
        </ul>
        {block.footnote ? <p className={s.muted}>{block.footnote}</p> : null}
      </div>
    </section>
  );
}
