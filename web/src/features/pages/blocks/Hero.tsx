import { safeImageUrl } from "@/features/blog/markdownUrls";
import { SITE_OWNER } from "@/features/site/navigation";
import { BlockLink, headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { AvailabilityLine, type Availability } from "./AvailabilityLine";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./Hero.module.css";

/**
 * Accroche : le seul h1 de la page. Avec un portrait, une signature le
 * precede : portrait rond, nom, bio et disponibilite (si elle est connue).
 */
export function Hero({
  block,
  availability,
}: Readonly<{ block: BlockOf<"hero">; availability: Availability | null }>) {
  const portrait = block.portrait ? safeImageUrl(block.portrait.url) : "";
  return (
    <section
      id={block.id}
      className={styles.hero}
      aria-labelledby={headingId(block.id)}
    >
      <div className={`${s.inner} ${styles.content}`}>
        {portrait && block.portrait ? (
          <div className={styles.signature}>
            {/* Le public ne fournit pas width/height : la taille fixe evite le CLS. */}
            {/* eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise */}
            <img
              className={styles.portrait}
              src={portrait}
              alt={block.portrait.alt}
              width={44}
              height={44}
            />
            <div className={styles.signatureText}>
              <p className={styles.name}>{SITE_OWNER}</p>
              <div className={styles.signatureMeta}>
                {block.bio ? (
                  <Prose source={block.bio} className={styles.bio} />
                ) : null}
                {availability ? (
                  <AvailabilityLine
                    availability={availability}
                    className={styles.availability}
                  />
                ) : null}
              </div>
            </div>
          </div>
        ) : null}
        <div className={styles.copy}>
          {block.eyebrow ? <p className={s.eyebrow}>{block.eyebrow}</p> : null}
          <h1 id={headingId(block.id)} className={styles.title}>
            {block.title}
          </h1>
          <p className={styles.lead}>{block.lead}</p>
        </div>
        <div className={s.actions}>
          <BlockLink href={block.primaryCta.href} className={s.button}>
            {block.primaryCta.label}
          </BlockLink>
          {block.secondaryCta ? (
            <BlockLink
              href={block.secondaryCta.href}
              className={s.buttonSecondary}
            >
              {block.secondaryCta.label}
            </BlockLink>
          ) : null}
        </div>
      </div>
    </section>
  );
}
