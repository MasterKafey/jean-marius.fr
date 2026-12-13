import { BlockLink, headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { AvailabilityLine, type Availability } from "./AvailabilityLine";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./CallToAction.module.css";

/**
 * Appel a l'action sans bandeau : filet au-dessus, titre, texte, puis la
 * disponibilite en texte simple (point colore selon le statut). Sans libelle
 * (API en panne), rien n'est affiche.
 */
export function CallToAction({
  block,
  availability,
}: Readonly<{ block: BlockOf<"cta">; availability: Availability | null }>) {
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={headingId(block.id)}
    >
      <div className={s.inner}>
        <div className={styles.copy}>
          <h2 id={headingId(block.id)} className={`${s.title} ${styles.title}`}>
            {block.title}
          </h2>
          {block.text ? <Prose source={block.text} /> : null}
          {block.showAvailability && availability ? (
            <AvailabilityLine availability={availability} />
          ) : null}
        </div>
        <div className={s.actions}>
          <BlockLink href={block.button.href} className={s.button}>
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
