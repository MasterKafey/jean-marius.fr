/**
 * IP du visiteur : l'entree la plus a droite de `x-forwarded-for`, celle que
 * pose l'unique proxy de confiance devant le front. Les entrees de gauche
 * viennent du client et peuvent etre forgees. `null` sans entree utilisable.
 */
export function clientIpFrom(forwardedFor: string | null): string | null {
  const last = forwardedFor?.split(",").at(-1)?.trim() ?? "";
  return last === "" ? null : last;
}
