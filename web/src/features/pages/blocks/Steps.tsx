import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";

/**
 * Etapes en cartes. Numerotees : liste ordonnee, le numero « 01 » n'est
 * qu'un repere visuel (la liste porte deja l'ordre). Sinon : liste simple,
 * avec le sur-titre saisi. Deux ou quatre cartes par ligne, sinon trois.
 */
export function Steps({ block }: Readonly<{ block: BlockOf<"steps"> }>) {
  const List = block.numbered ? "ol" : "ul";
  const grid = block.items.length % 3 === 0 ? s.grid3 : s.grid2;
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
        <List role="list" className={grid}>
          {block.items.map((item, index) => (
            <li key={index} className={s.card}>
              {block.numbered ? (
                <p className={s.eyebrow}>
                  <span aria-hidden="true">
                    {String(index + 1).padStart(2, "0")}
                  </span>
                  {item.label ? <> · {item.label}</> : null}
                </p>
              ) : item.label ? (
                <p className={s.eyebrow}>{item.label}</p>
              ) : null}
              <h3 className={s.cardTitle}>{item.title}</h3>
              <p className={s.muted}>{item.text}</p>
            </li>
          ))}
        </List>
      </div>
    </section>
  );
}
