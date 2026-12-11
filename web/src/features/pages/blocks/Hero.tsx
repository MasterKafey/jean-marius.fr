import { safeImageUrl } from "@/features/blog/markdownUrls";
import { BlockLink, headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";
import styles from "./Hero.module.css";

/** Accroche : le seul h1 de la page. */
export function Hero({ block }: Readonly<{ block: BlockOf<"hero"> }>) {
  const portrait = block.portrait ? safeImageUrl(block.portrait.url) : "";
  return (
    <section id={block.id} aria-labelledby={headingId(block.id)}>
      <div className={styles.inner}>
        {block.eyebrow ? <p className={s.eyebrow}>{block.eyebrow}</p> : null}
        <h1 id={headingId(block.id)} className={styles.title}>
          {block.title}
        </h1>
        <p className={styles.lead}>{block.lead}</p>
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
        {portrait || block.bio ? (
          <div className={styles.person}>
            {portrait && block.portrait ? (
              // Le public ne fournit pas width/height : la taille fixe evite le CLS.
              // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
              <img
                className={styles.portrait}
                src={portrait}
                alt={block.portrait.alt}
                width={64}
                height={64}
              />
            ) : null}
            {block.bio ? (
              <Prose source={block.bio} className={styles.bio} />
            ) : null}
          </div>
        ) : null}
      </div>
    </section>
  );
}
