const dateParts = new Intl.DateTimeFormat("fr-FR", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Europe/Paris",
});

const DAY_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;

/**
 * « 18 avril 2026 » (« 1er mai 2026 » le premier du mois), a Europe/Paris.
 * Accepte un jour calendaire `AAAA-MM-JJ`, un instant ISO ou une `Date`.
 */
export function formatFrenchDate(input: string | Date): string {
  const dayOnly = typeof input === "string" ? DAY_ONLY.exec(input) : null;
  // Jour calendaire -> 12:00 UTC : meme jour dans tout fuseau, Paris compris.
  const date = dayOnly
    ? new Date(
        Date.UTC(
          Number(dayOnly[1]),
          Number(dayOnly[2]) - 1,
          Number(dayOnly[3]),
          12,
        ),
      )
    : new Date(input);
  const parts = dateParts.formatToParts(date);
  const part = (type: string) =>
    parts.find((p) => p.type === type)?.value ?? "";
  const day = part("day") === "1" ? "1er" : part("day");
  return `${day} ${part("month")} ${part("year")}`;
}
