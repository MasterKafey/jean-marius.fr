import { BlockLink, headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./CallToAction.module.css";

/**
 * Bandeau d'appel a l'action (`--band*`), qui redefinit `--focus`. La
 * disponibilite y est une simple ligne de texte, jamais un badge : le badge
 * reste dans l'en-tete. Sans libelle (API en panne), rien n'est affiche.
 */
export function CallToAction({
  block,
  availability,
}: Readonly<{ block: BlockOf<"cta">; availability: string | null }>) {
  return (
    <section
      id={block.id}
      className={styles.band}
      aria-labelledby={headingId(block.id)}
    >
      <div className={styles.inner}>
        <div className={styles.copy}>
          <h2 id={headingId(block.id)} className={styles.title}>
            {block.title}
          </h2>
          {block.text ? (
            <Prose source={block.text} className={styles.text} />
          ) : null}
          {block.showAvailability && availability ? (
            <p className={styles.availability}>{availability}</p>
          ) : null}
        </div>
        <div className={styles.actions}>
          <BlockLink href={block.button.href} className={styles.button}>
            {block.button.label}
          </BlockLink>
          {block.secondary ? (
            <BlockLink href={block.secondary.href} className={s.textLink}>
              {block.secondary.label}
            </BlockLink>
          ) : null}
        </div>
      </div>
    </section>
  );
}
