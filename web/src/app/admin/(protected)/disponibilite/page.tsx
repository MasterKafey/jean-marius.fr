import { requireSession } from "@/features/auth/requireSession";
import { AvailabilityForm } from "@/features/availability/AvailabilityForm";
import { tomorrowInParis } from "@/features/availability/tomorrowInParis";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import styles from "./page.module.css";

async function currentAvailability() {
  // Lecture fraiche (sans cache Next) : l'agent peut avoir modifie la
  // disponibilite directement via l'API, et un pre-remplissage perime
  // ecraserait ce changement a l'enregistrement suivant. Delai borne : une
  // API lente ne doit pas bloquer la page.
  try {
    const { data, response } = await publicApi.GET("/api/availability", {
      cache: "no-store",
      signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
    });
    if (!response.ok || data === undefined) {
      console.error(
        `AvailabilityPage: unexpected API response (${response.status})`,
      );
      return null;
    }
    return data;
  } catch (cause) {
    console.error("AvailabilityPage: API unreachable", cause);
    return null;
  }
}

export default async function AvailabilityPage() {
  await requireSession("/admin/disponibilite");
  const current = await currentAvailability();

  // Sans lecture fiable, ne pas proposer un formulaire pre-rempli a
  // « Disponible » : l'enregistrer ecraserait la vraie valeur.
  if (current === null) {
    return (
      <>
        <h1>Disponibilité</h1>
        <div role="alert" className={styles.alert}>
          <p className={styles.message}>
            Impossible de lire la disponibilité actuelle, réessayez.
          </p>
          <a href="/admin/disponibilite" className={styles.retry}>
            Recharger la page
          </a>
        </div>
      </>
    );
  }

  const status = current.effectiveStatus;

  return (
    <>
      <h1>Disponibilité</h1>
      <AvailabilityForm
        initial={{
          status,
          availableFrom:
            status === "available_from" ? (current.availableFrom ?? "") : "",
          message: current.message ?? "",
        }}
        minDate={tomorrowInParis()}
      />
    </>
  );
}
