import { connection } from "next/server";
import type { AvailabilityView } from "./getAvailability";
import {
  effectiveAvailabilityStatus,
  formatAvailability,
} from "./formatAvailability";
import { getAvailability } from "./getAvailability";
import styles from "./AvailabilityBadge.module.css";

// Point colore par statut : `--ok`, `--warn`, `--muted`. Le libelle porte
// toujours le sens, la couleur ne fait que l'appuyer.
const VARIANTS: Record<
  AvailabilityView["effectiveStatus"],
  string | undefined
> = {
  available: styles.variantOk,
  available_from: styles.variantWarn,
  on_mission: styles.variantNeutral,
};

export async function AvailabilityBadge({
  compact = false,
  className,
}: Readonly<{ compact?: boolean; className?: string }> = {}) {
  // Le badge depend de l'API, injoignable au `next build` : sans cela la page
  // serait prerendue sans badge. `connection()` limite le rendu dynamique a
  // ce composant ; `getAvailability` lit l'API sans cache de donnees.
  await connection();
  const availability = await getAvailability();
  if (availability === null) {
    // Aucun element, pas meme un conteneur vide.
    return null;
  }

  // Meme instant pour le libelle et l'attribut : jamais d'incoherence.
  const now = new Date();
  const status = effectiveAvailabilityStatus(availability, now);
  const classes = [
    styles.badge,
    VARIANTS[status],
    compact ? styles.compact : null,
    className,
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <div className={classes} data-status={status}>
      <p className={styles.label}>{formatAvailability(availability, now)}</p>
      {!compact && availability.message ? (
        <p className={styles.message}>{availability.message}</p>
      ) : null}
    </div>
  );
}
