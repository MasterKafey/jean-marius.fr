/** Espace fine insecable (U+202F), celle que `Intl.NumberFormat('fr-FR')` met entre les milliers. */
const NNBSP = " ";

const numbers = new Intl.NumberFormat("fr-FR");

export type FigureValue = Readonly<{
  value: number;
  unit: string | null;
  approximate: boolean;
}>;

/**
 * Chiffre cle en deux morceaux : le nombre (« 1 142 », « ≈ 170 ») et l'unite
 * (« % », « requêtes »). Le nombre ne contient que des espaces fines
 * insecables et ne passe jamais a la ligne ; l'unite est rendue dans sa
 * propre boite, qui peut passer sous le nombre quand la cellule est etroite.
 */
export function figureParts({
  value,
  unit,
  approximate,
}: FigureValue): Readonly<{ number: string; unit: string | null }> {
  const number = numbers.format(value);
  return {
    number: approximate ? `≈${NNBSP}${number}` : number,
    unit: unit ? unit : null,
  };
}

/**
 * Chiffre cle en texte : « 1 142 », « 86,8 % », « ≈ 170 ». Toutes les espaces
 * sont des espaces fines insecables ; le retour a la ligne entre nombre et
 * unite est porte par le rendu (`Figures`), pas par le texte.
 */
export function formatFigure(figure: FigureValue): string {
  const { number, unit } = figureParts(figure);
  return unit ? `${number}${NNBSP}${unit}` : number;
}

/** Separateur entre le nombre et son unite. */
export const FIGURE_UNIT_SEPARATOR = NNBSP;

const longDate = new Intl.DateTimeFormat("fr-FR", {
  dateStyle: "long",
  timeZone: "Europe/Paris",
});

const DAY = /^(\d{4})-(\d{2})-(\d{2})$/;

/**
 * Jour calendaire `AAAA-MM-JJ` en date longue : « 30 juin 2025 ». Le jour est
 * place a 12:00 UTC, donc le meme a Europe/Paris quel que soit le fuseau du
 * serveur. Une valeur hors format est rendue telle quelle.
 */
export function formatLongDate(day: string): string {
  const match = DAY.exec(day);
  if (!match) {
    return day;
  }
  const [, year, month, date] = match;
  return longDate.format(
    new Date(Date.UTC(Number(year), Number(month) - 1, Number(date), 12)),
  );
}
