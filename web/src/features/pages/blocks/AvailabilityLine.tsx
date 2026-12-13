import type { AvailabilityView } from "@/features/availability/getAvailability";
import s from "./section.module.css";

/** Libelle de disponibilite et statut effectif au meme instant. */
export type Availability = Readonly<{
  label: string;
  status: AvailabilityView["effectiveStatus"];
}>;

// Meme code couleur que le badge de /contact : `--ok`, `--warn`, `--muted`.
const DOTS: Record<Availability["status"], string | undefined> = {
  available: s.dotOk,
  available_from: s.dotWarn,
  on_mission: s.dotMuted,
};

/**
 * Disponibilite en une ligne de texte, jamais un badge. Le point colore, pose
 * par le CSS, suit le statut (pas le libelle) ; le libelle porte le sens.
 */
export function AvailabilityLine({
  availability,
  className,
}: Readonly<{ availability: Availability; className?: string }>) {
  const classes = [s.availability, DOTS[availability.status], className]
    .filter(Boolean)
    .join(" ");
  return <p className={classes}>{availability.label}</p>;
}
