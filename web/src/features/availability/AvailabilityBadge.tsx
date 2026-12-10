import { connection } from "next/server";
import { formatAvailability } from "./formatAvailability";
import { getAvailability } from "./getAvailability";
import styles from "./AvailabilityBadge.module.css";

export async function AvailabilityBadge() {
  // Le badge depend de l'API, injoignable au `next build` : sans cela la page
  // serait prerendue sans badge, sans tag a invalider. `connection()` limite
  // le rendu dynamique a ce composant ; le cache de donnees (60 s + tag)
  // de `getAvailability` reste actif.
  await connection();
  const availability = await getAvailability();
  if (availability === null) {
    return null;
  }

  return (
    <div className={styles.badge} data-status={availability.effectiveStatus}>
      <p className={styles.label}>{formatAvailability(availability)}</p>
      {availability.message ? (
        <p className={styles.message}>{availability.message}</p>
      ) : null}
    </div>
  );
}
