import { BlockLink, headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";
import styles from "./Reviews.module.css";

type Source = BlockOf<"reviews">["reviews"][number]["source"];

const SOURCE_LABELS: Record<Source, string> = {
  malt: "Malt",
  codeur: "Codeur",
  linkedin: "LinkedIn",
};

/**
 * Avis de source verifiable : la source renvoie a l'avis d'origine, pour que le
 * visiteur puisse le verifier. La note s'ecrit en texte, jamais en etoiles
 * seules. Pas de JSON-LD.
 */
export function Reviews({ block }: Readonly<{ block: BlockOf<"reviews"> }>) {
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
        <div className={s.grid2}>
          {block.reviews.map((review, index) => (
            <figure key={index} className={styles.review}>
              <blockquote className={styles.text}>
                <p>«&nbsp;{review.text}&nbsp;»</p>
              </blockquote>
              {review.rating !== null ? (
                <p className={styles.rating}>Note : {review.rating}/5</p>
              ) : null}
              <figcaption className={styles.caption}>
                {review.author}
                {review.authorRole ? `, ${review.authorRole}` : null} ·{" "}
                <BlockLink href={review.sourceUrl} className={s.inlineLink}>
                  {SOURCE_LABELS[review.source]}
                </BlockLink>
              </figcaption>
            </figure>
          ))}
        </div>
      </div>
    </section>
  );
}
