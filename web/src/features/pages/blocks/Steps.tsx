import { headingId } from "../BlockLink";
import type { BlockOf } from "../getPage";
import s from "./section.module.css";

/**
 * Etapes en lignes separees par des filets, comme la checklist. Numerotees :
 * liste ordonnee, le numero « 01 » n'est qu'un repere visuel (la liste porte
 * deja l'ordre). Sinon : liste simple, avec le sur-titre saisi. A partir de
 * 64rem, titre a gauche et etapes a droite.
 */
export function Steps({ block }: Readonly<{ block: BlockOf<"steps"> }>) {
  const List = block.numbered ? "ol" : "ul";
  return (
    <section
      id={block.id}
      className={s.section}
      aria-labelledby={headingId(block.id)}
    >
      <div className={`${s.inner} ${s.split}`}>
        <div className={s.head}>
          <h2 id={headingId(block.id)} className={s.title}>
            {block.title}
          </h2>
        </div>
        <List role="list" className={s.rows}>
          {block.items.map((item, index) => (
            <li key={index}>
              {block.numbered ? (
                <span aria-hidden="true" className={s.number}>
                  {String(index + 1).padStart(2, "0")}
                </span>
              ) : null}
              <div className={s.rowContent}>
                {item.label ? <p className={s.meta}>{item.label}</p> : null}
                <h3 className={s.itemTitle}>{item.title}</h3>
                <p className={s.muted}>{item.text}</p>
              </div>
            </li>
          ))}
        </List>
      </div>
    </section>
  );
}
