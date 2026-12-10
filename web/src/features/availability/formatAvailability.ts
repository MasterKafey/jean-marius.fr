import type { AvailabilityView } from "./getAvailability";

const dateFormat = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Europe/Paris",
});

/** `Y-m-d` -> Date a 12:00 UTC : meme jour calendaire dans tout fuseau, Paris compris. */
function parseDay(ymd: string): Date {
  const [year, month, day] = ymd.split("-").map(Number);
  return new Date(Date.UTC(year ?? 0, (month ?? 1) - 1, day ?? 1, 12));
}

export function formatAvailability(view: AvailabilityView): string {
  switch (view.effectiveStatus) {
    case "available_from":
      return view.availableFrom
        ? `Disponible à partir du ${dateFormat.format(parseDay(view.availableFrom))}`
        : "Disponible";
    case "on_mission":
      return "En mission";
    case "available":
      return "Disponible";
  }
}
