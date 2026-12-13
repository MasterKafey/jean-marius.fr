import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import { Prose } from "./Prose";
import s from "./section.module.css";

/** Texte libre ; sans titre, la section n'a pas de nom (ce n'est pas un repere). */
export function RichText({ block }: Readonly<{ block: BlockOf<"rich_text"> }>) {
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={block.title ? headingId(block.id) : undefined}
    >
      <div className={s.inner}>
        {block.title ? (
          <h2 id={headingId(block.id)} className={s.title}>
            {block.title}
          </h2>
        ) : null}
        <Prose source={block.body} />
      </div>
    </section>
  );
}
