/** Espaces admises entre les chiffres (« 1 000 », espaces fines insecables comprises). */
const SPACES = /[\s  ]/g;
const NUMBER = /^-?\d+(?:\.\d+)?$/;

/**
 * « Valeur » saisie → nombre. La virgule decimale est acceptee (« 86,84 » →
 * 86.84). Ce qui n'est pas un nombre est renvoye tel quel : l'API repond
 * « Valeur invalide. » et la saisie reste visible.
 */
export function parseFigureValue(raw: string): number | string {
  const normalised = raw.replace(SPACES, "").replace(",", ".");
  return NUMBER.test(normalised) ? Number(normalised) : raw;
}
