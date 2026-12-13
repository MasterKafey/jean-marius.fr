import s from "./section.module.css";

/**
 * Disponibilite en une ligne de texte, jamais un badge. Le point vert, pose
 * par le CSS, ne precede qu'un libelle qui commence par « Disponible ».
 */
export function AvailabilityLine({
  label,
  className,
}: Readonly<{ label: string; className?: string }>) {
  const classes = [s.availability];
  if (label.startsWith("Disponible")) {
    classes.push(s.available);
  }
  if (className) {
    classes.push(className);
  }
  return <p className={classes.join(" ")}>{label}</p>;
}
