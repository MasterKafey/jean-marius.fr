/** Lendemain (AAAA-MM-JJ) du jour courant a Europe/Paris. */
export function tomorrowInParis(now: Date = new Date()): string {
  // La locale en-CA formate en AAAA-MM-JJ.
  const today = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Europe/Paris",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(now);
  const [year = 0, month = 1, day = 1] = today.split("-").map(Number);
  return new Date(Date.UTC(year, month - 1, day + 1))
    .toISOString()
    .slice(0, 10);
}
