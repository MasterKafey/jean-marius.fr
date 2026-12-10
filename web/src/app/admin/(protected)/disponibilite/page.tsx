import { AvailabilityForm } from "@/features/availability/AvailabilityForm";
import { tomorrowInParis } from "@/features/availability/tomorrowInParis";
import { publicApi } from "@/lib/api/client";

async function currentAvailability() {
  // Lecture fraiche (sans cache Next) : l'agent peut avoir modifie la
  // disponibilite directement via l'API, et un pre-remplissage perime
  // ecraserait ce changement a l'enregistrement suivant.
  try {
    const { data } = await publicApi.GET("/api/availability", {
      cache: "no-store",
    });
    return data ?? null;
  } catch {
    return null;
  }
}

export default async function AvailabilityPage() {
  const current = await currentAvailability();
  const status = current?.effectiveStatus ?? "available";

  return (
    <>
      <h1>Disponibilité</h1>
      <AvailabilityForm
        initial={{
          status,
          availableFrom:
            status === "available_from" ? (current?.availableFrom ?? "") : "",
          message: current?.message ?? "",
        }}
        minDate={tomorrowInParis()}
      />
    </>
  );
}
