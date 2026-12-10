/**
 * Conversion entre un champ `datetime-local` (heure murale de Paris, sans
 * fuseau) et un instant ISO 8601 avec decalage, sans bibliotheque de dates.
 *
 * Aux changements d'heure :
 * - une heure qui n'existe pas (2027-03-28T02:30, sautee au passage a l'heure
 *   d'ete) est refusee : `toIso` renvoie `null` et l'interface affiche
 *   « Date invalide. » ;
 * - une heure qui existe deux fois (2027-10-31T02:30, au retour a l'heure
 *   d'hiver) prend sa premiere occurrence, en heure d'ete (+02:00).
 */

const TIME_ZONE = "Europe/Paris";

const parisParts = new Intl.DateTimeFormat("en-GB", {
  timeZone: TIME_ZONE,
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
  hour: "2-digit",
  minute: "2-digit",
  second: "2-digit",
  hourCycle: "h23",
});

const LOCAL = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/;

type Wall = {
  year: number;
  month: number;
  day: number;
  hour: number;
  minute: number;
  second: number;
};

/** Heure murale de Paris a l'instant `ms`. */
function wallAt(ms: number): Wall {
  const parts = parisParts.formatToParts(new Date(ms));
  const part = (type: Intl.DateTimeFormatPartTypes) =>
    Number(parts.find((p) => p.type === type)?.value);
  return {
    year: part("year"),
    month: part("month"),
    day: part("day"),
    hour: part("hour"),
    minute: part("minute"),
    second: part("second"),
  };
}

/** L'heure murale lue comme si elle etait en UTC (en millisecondes). */
function wallAsUtc(wall: Wall): number {
  return Date.UTC(
    wall.year,
    wall.month - 1,
    wall.day,
    wall.hour,
    wall.minute,
    wall.second,
  );
}

/** Decalage de Paris par rapport a UTC a l'instant `ms`, en millisecondes. */
function offsetAt(ms: number): number {
  return (
    wallAsUtc(wallAt(Math.floor(ms / 1000) * 1000)) -
    Math.floor(ms / 1000) * 1000
  );
}

const pad = (n: number, size = 2) => String(n).padStart(size, "0");

function formatOffset(offsetMs: number): string {
  const minutes = Math.round(offsetMs / 60_000);
  const sign = minutes < 0 ? "-" : "+";
  const abs = Math.abs(minutes);
  return `${sign}${pad(Math.floor(abs / 60))}:${pad(abs % 60)}`;
}

function parseLocal(local: string): Wall | null {
  const match = LOCAL.exec(local);
  if (!match) {
    return null;
  }
  const [, year, month, day, hour, minute, second] = match;
  const wall: Wall = {
    year: Number(year),
    month: Number(month),
    day: Number(day),
    hour: Number(hour),
    minute: Number(minute),
    second: Number(second ?? "0"),
  };
  // Rejette 30 fevrier, 24:00, 10:60… : la date doit se relire a l'identique.
  const check = new Date(wallAsUtc(wall));
  if (
    check.getUTCFullYear() !== wall.year ||
    check.getUTCMonth() + 1 !== wall.month ||
    check.getUTCDate() !== wall.day ||
    check.getUTCHours() !== wall.hour ||
    check.getUTCMinutes() !== wall.minute ||
    check.getUTCSeconds() !== wall.second
  ) {
    return null;
  }
  return wall;
}

/**
 * `2027-07-14T09:00` (heure de Paris) → `2027-07-14T09:00:00+02:00`.
 * `null` si la valeur est mal formee ou si cette heure n'existe pas a Paris.
 */
export function toIso(local: string): string | null {
  const wall = parseLocal(local);
  if (wall === null) {
    return null;
  }
  const asUtc = wallAsUtc(wall);
  const day = 24 * 3600 * 1000;
  // Decalages possibles autour de cette date ; le plus grand donne l'instant le
  // plus tot, donc la premiere occurrence d'une heure ambigue.
  const offsets = [
    ...new Set([offsetAt(asUtc - day), offsetAt(asUtc + day)]),
  ].sort((a, b) => b - a);
  for (const offset of offsets) {
    const instant = asUtc - offset;
    if (wallAsUtc(wallAt(instant)) === asUtc) {
      return (
        `${pad(wall.year, 4)}-${pad(wall.month)}-${pad(wall.day)}` +
        `T${pad(wall.hour)}:${pad(wall.minute)}:${pad(wall.second)}` +
        formatOffset(offset)
      );
    }
  }
  return null;
}

/**
 * Instant ISO 8601 → valeur `datetime-local` a l'heure de Paris
 * (`AAAA-MM-JJTHH:MM`). Chaine vide si la date manque ou est illisible.
 */
export function fromIso(iso: string | null | undefined): string {
  if (!iso) {
    return "";
  }
  const ms = Date.parse(iso);
  if (Number.isNaN(ms)) {
    return "";
  }
  const wall = wallAt(ms);
  return (
    `${pad(wall.year, 4)}-${pad(wall.month)}-${pad(wall.day)}` +
    `T${pad(wall.hour)}:${pad(wall.minute)}`
  );
}
