import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./Faq.module.css";

/**
 * Questions frequentes, toutes depliees et separees par des filets : une
 * question par h3, sa reponse en Markdown.
 */
export function Faq({ block }: Readonly<{ block: BlockOf<"faq"> }>) {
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
        <div className={styles.items}>
          {block.items.map((item, index) => (
            <div key={index} className={styles.item}>
              <h3 className={s.itemTitle}>{item.question}</h3>
              <Prose source={item.answer} />
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
