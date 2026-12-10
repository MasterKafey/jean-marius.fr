import type { AvailabilityView } from "./getAvailability";

const dateParts = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Europe/Paris",
});

// La locale en-CA formate en AAAA-MM-JJ.
const parisDay = new Intl.DateTimeFormat("en-CA", {
  timeZone: "Europe/Paris",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

/** `Y-m-d` -> Date a 12:00 UTC : meme jour calendaire dans tout fuseau, Paris compris. */
function parseDay(ymd: string): Date {
  const [year, month, day] = ymd.split("-").map(Number);
  return new Date(Date.UTC(year ?? 0, (month ?? 1) - 1, day ?? 1, 12));
}

/** « 1er » pour le premier jour du mois, le nombre sinon. */
function formatDay(ymd: string): string {
  const parts = dateParts.formatToParts(parseDay(ymd));
  const part = (type: string) =>
    parts.find((p) => p.type === type)?.value ?? "";
  const day = part("day") === "1" ? "1er" : part("day");
  return `${day} ${part("month")} ${part("year")}`;
}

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
        ? `Disponible à partir du ${formatDay(view.availableFrom)}`
        : "Disponible";
    case "on_mission":
      return "En mission";
    case "available":
      return "Disponible";
  }
}
