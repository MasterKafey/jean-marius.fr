import { formatAvailability } from "./formatAvailability";
import { getAvailability } from "./getAvailability";
import styles from "./AvailabilityBadge.module.css";

export async function AvailabilityBadge() {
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
