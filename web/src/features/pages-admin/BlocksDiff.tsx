import type { FieldDiff } from "@/features/articles/diffContent";
import { RevisionDiff } from "@/features/articles/RevisionDiff";
import { BLOCK_TYPE_LABELS, blockTitle } from "./blockLabels";
import type { BlockChange } from "./diffBlocks";
import type { CaseStudyOption } from "./types";
import styles from "./BlocksDiff.module.css";

function kindLabel(change: BlockChange): string {
  switch (change.kind) {
    case "added":
      return `Bloc ajouté, en position ${change.index + 1}`;
    case "removed":
      return "Bloc retiré";
    case "moved":
      return "Bloc déplacé";
    case "changed":
      return change.from === undefined
        ? "Bloc modifié"
        : "Bloc modifié et déplacé";
    case "unchanged":
      return "Bloc inchangé";
  }
}

/** Deplacement en diff : « Position : 2 → 3 », retire puis ajoute. */
function position(change: BlockChange): FieldDiff<string>[] {
  if (change.from === undefined || change.to === undefined) {
    return [];
  }
  return [
    {
      field: "position",
      label: "Position",
      kind: "changed",
      parts: [
        { value: String(change.from + 1), removed: true },
        { value: " → " },
        { value: String(change.to + 1), added: true },
      ],
    },
  ];
}

/**
 * Blocs de la revision compares aux blocs en ligne (`diffBlocks`) : chaque
 * bloc ajoute, retire, deplace ou modifie, avec ses champs en `ins`/`del`
 * (annonces aux lecteurs d'ecran) ; les blocs inchanges sont replies. Rend
 * ce que `diffBlocks` renvoie, sans supposer qu'un echange signale les deux
 * blocs.
 */
export function BlocksDiff({
  changes,
  caseStudies,
}: Readonly<{
  changes: readonly BlockChange[];
  caseStudies: readonly CaseStudyOption[];
}>) {
  const caseStudyTitle = (id: string) =>
    caseStudies.find((study) => study.id === id)?.label;
  const shown = changes.filter((change) => change.kind !== "unchanged");
  const unchanged = changes.filter((change) => change.kind === "unchanged");
  const name = (change: BlockChange) =>
    `${BLOCK_TYPE_LABELS[change.type]} — ${blockTitle(change.block, caseStudyTitle)}`;

  return (
    <div className={styles.diff}>
      {shown.length === 0 ? <p>Aucun bloc modifié.</p> : null}
      {shown.map((change) => {
        const headingId = `block-diff-${change.id}`;
        // Bloc ajoute ou retire : ses champs vides n'apprennent rien.
        const fields = (change.fields ?? []).filter(
          (field) =>
            field.kind === "changed" ||
            (change.kind !== "added" && change.kind !== "removed"),
        );
        return (
          <section
            key={change.id}
            className={styles.block}
            data-kind={change.kind}
            aria-labelledby={headingId}
          >
            <h3 id={headingId} className={styles.title}>
              {name(change)}
            </h3>
            <p className={styles.kind}>{kindLabel(change)}</p>
            <RevisionDiff
              fields={[...position(change), ...fields]}
              idPrefix={`diff-${change.id}-`}
              headingLevel={4}
            />
          </section>
        );
      })}
      {unchanged.length > 0 ? (
        <details className={styles.unchanged}>
          <summary className={styles.summary}>
            Blocs inchangés ({unchanged.length})
          </summary>
          <ul className={styles.list}>
            {unchanged.map((change) => (
              <li key={change.id}>
                {change.index + 1}. {name(change)}
              </li>
            ))}
          </ul>
        </details>
      ) : null}
    </div>
  );
}
