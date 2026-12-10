import { formatFrenchDate } from "@/lib/formatFrenchDate";
import type { AvailabilityView } from "./getAvailability";

// La locale en-CA formate en AAAA-MM-JJ.
const parisDay = new Intl.DateTimeFormat("en-CA", {
  timeZone: "Europe/Paris",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

/**
 * Statut effectif au moment du rendu. Le cache de donnees de Next peut servir
 * une vue calculee la veille : une date atteinte (jour courant a Europe/Paris
 * inclus) vaut « Disponible » sans attendre l'API.
 */
export function effectiveAvailabilityStatus(
  view: AvailabilityView,
  now: Date = new Date(),
): AvailabilityView["effectiveStatus"] {
  if (
    view.effectiveStatus === "available_from" &&
    view.availableFrom &&
    view.availableFrom <= parisDay.format(now)
  ) {
    return "available";
  }
  return view.effectiveStatus;
}

export function formatAvailability(
  view: AvailabilityView,
  now: Date = new Date(),
): string {
  switch (effectiveAvailabilityStatus(view, now)) {
    case "available_from":
      return view.availableFrom
        ? `Disponible à partir du ${formatFrenchDate(view.availableFrom)}`
        : "Disponible";
    case "on_mission":
      return "En mission";
    case "available":
      return "Disponible";
  }
}
