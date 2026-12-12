/** Espace fine insecable (U+202F), celle que `Intl.NumberFormat('fr-FR')` met entre les milliers. */
const NNBSP = " ";

const numbers = new Intl.NumberFormat("fr-FR");

export type FigureValue = Readonly<{
  value: number;
  unit: string | null;
  approximate: boolean;
}>;

/**
 * Chiffre cle : « 1 142 », « 86,8 % », « ≈ 170 ». Toutes les espaces sont des
 * espaces fines insecables : la valeur ne passe pas a la ligne (le CSS ne
 * coupe, avec `overflow-wrap: anywhere`, qu'une unite trop longue pour 360 px).
 */
export function formatFigure({
  value,
  unit,
  approximate,
}: FigureValue): string {
  const number = numbers.format(value);
  const withUnit = unit ? `${number}${NNBSP}${unit}` : number;
  return approximate ? `≈${NNBSP}${withUnit}` : withUnit;
}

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
