import { BlockLink } from "./BlockLink";
import { formatFigure, type FigureValue } from "./formatFigure";
import styles from "./Figures.module.css";

type FigureItem = FigureValue &
  Readonly<{ label: string; sourceUrl?: string | null }>;

/**
 * Chiffres cles en `dl`, rendu unique (bloc « Chiffres clés », etude de cas) :
 * une rangee sous un filet, deux colonnes sur mobile, jusqu'a quatre quand la
 * place le permet. Valeur au-dessus du libelle (ordre visuel pose par le CSS,
 * l'ordre du DOM reste dt puis dd). Avec `withSources`, un chiffre qui a une
 * source ajoute un lien « Source » (zone tactile de 44 px).
 */
export function Figures({
  figures,
  withSources = false,
}: Readonly<{ figures: readonly FigureItem[]; withSources?: boolean }>) {
  return (
    <div className={styles.container}>
      <dl className={styles.figures} data-count={figures.length}>
        {figures.map((figure, index) => (
          <div key={index} className={styles.figure}>
            <dt>{figure.label}</dt>
            <dd className={styles.value}>{formatFigure(figure)}</dd>
            {withSources && figure.sourceUrl ? (
              <dd className={styles.source}>
                <BlockLink href={figure.sourceUrl}>
                  Source
                  <span className="visually-hidden"> : {figure.label}</span>
                </BlockLink>
              </dd>
            ) : null}
          </div>
        ))}
      </dl>
    </div>
  );
}
