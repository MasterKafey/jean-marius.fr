import { BlockLink } from "./BlockLink";
import {
  FIGURE_UNIT_SEPARATOR,
  figureParts,
  type FigureValue,
} from "./formatFigure";
import styles from "./Figures.module.css";

type FigureItem = FigureValue &
  Readonly<{ label: string; sourceUrl?: string | null }>;

/**
 * Chiffres cles en `dl`, rendu unique (bloc « Chiffres clés », etude de cas) :
 * une rangee sous un filet, deux colonnes sur mobile, jusqu'a quatre quand la
 * place le permet. Valeur au-dessus du libelle (ordre visuel pose par le CSS,
 * l'ordre du DOM reste dt puis dd). Avec `withSources`, un chiffre qui a une
 * source ajoute un lien « Source » (zone tactile de 44 px). Le nombre ne se
 * coupe jamais ; l'unite, dans sa propre boite, passe dessous si la cellule
 * est trop etroite (texte accessible identique a `formatFigure`).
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
            <FigureValueText figure={figure} />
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

function FigureValueText({ figure }: Readonly<{ figure: FigureValue }>) {
  const { number, unit } = figureParts(figure);
  return (
    <dd className={styles.value}>
      <span className={styles.number}>
        {unit ? `${number}${FIGURE_UNIT_SEPARATOR}` : number}
      </span>
      {unit ? <span className={styles.unit}>{unit}</span> : null}
    </dd>
  );
}
