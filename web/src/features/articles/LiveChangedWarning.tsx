import styles from "./LiveChangedWarning.module.css";

export const LIVE_CHANGED_WARNING =
  "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.";

/**
 * Le contenu en ligne a-t-il bougé depuis la révision ? Toute écriture
 * ultérieure à la révision avance `updatedAt` (une nouvelle révision repart
 * de sa propre date) : une modification directe de Jean, que l'approbation
 * écraserait, dans la plupart des cas.
 */
export function liveChangedSince(
  liveUpdatedAt: string,
  revisionCreatedAt: string,
): boolean {
  return Date.parse(liveUpdatedAt) > Date.parse(revisionCreatedAt);
}

/** Avertissement de la page de révision : pas de fusion, Jean relit le diff. */
export function LiveChangedWarning({
  liveUpdatedAt,
  revisionCreatedAt,
}: Readonly<{ liveUpdatedAt: string; revisionCreatedAt: string }>) {
  if (!liveChangedSince(liveUpdatedAt, revisionCreatedAt)) {
    return null;
  }
  return <p className={styles.warning}>{LIVE_CHANGED_WARNING}</p>;
}
