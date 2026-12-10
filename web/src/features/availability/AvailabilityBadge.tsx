import { connection } from "next/server";
import {
  effectiveAvailabilityStatus,
  formatAvailability,
} from "./formatAvailability";
import { getAvailability } from "./getAvailability";
import styles from "./AvailabilityBadge.module.css";

export async function AvailabilityBadge() {
  // Le badge depend de l'API, injoignable au `next build` : sans cela la page
  // serait prerendue sans badge. `connection()` limite le rendu dynamique a
  // ce composant ; `getAvailability` lit l'API sans cache de donnees.
  await connection();
  const availability = await getAvailability();
  if (availability === null) {
    return null;
  }

  // Meme instant pour le libelle et l'attribut : jamais d'incoherence.
  const now = new Date();

  return (
    <div
      className={styles.badge}
      data-status={effectiveAvailabilityStatus(availability, now)}
    >
      <p className={styles.label}>{formatAvailability(availability, now)}</p>
      {availability.message ? (
        <p className={styles.message}>{availability.message}</p>
      ) : null}
    </div>
  );
}
