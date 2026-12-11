import type { ReactNode } from "react";
import {
  bodyLines,
  bodySegments,
  onlyBlanks,
  revealWhitespace,
  splitTrailingBlanks,
  unchangedLinesLabel,
  type BodyLine,
  type CoverSide,
  type DiffPart,
  type FieldDiff,
} from "./diffContent";
import styles from "./RevisionDiff.module.css";

/** Champ compare, d'un article ou d'une page (cle quelconque). */
type AnyFieldDiff = FieldDiff<string>;

const NO_IMAGE = "Aucune image";
const MISSING_IMAGE = "Image introuvable";
const EMPTY = "Vide";

const isMarked = (part: DiffPart) =>
  part.added === true || part.removed === true;

/**
 * Texte d'un ajout ou d'un retrait, blancs invisibles rendus visibles : un
 * repere (⍽, →, ·) cache aux lecteurs d'ecran, qui lisent a la place le nom
 * du blanc (« espace insécable », « tabulation », « 2 espaces »).
 */
function Revealed({
  text,
  allSpaces = false,
}: Readonly<{ text: string; allSpaces?: boolean }>) {
  return (
    <>
      {revealWhitespace(text, allSpaces).map((token, index) =>
        "text" in token ? (
          token.text
        ) : (
          <span key={index} className={styles.blank} data-blank="">
            <span aria-hidden="true">{token.marker}</span>
            <span className={styles.srOnly}>{` [${token.spoken}] `}</span>
          </span>
        ),
      )}
    </>
  );
}

/**
 * Ajout ou retrait annonce aux lecteurs d'ecran (« ajouté : », « retiré : »,
 * masque visuellement mais lu) et marque autrement que par la couleur :
 * souligne pour `<ins>`, barre pour `<del>`.
 */
function Change({
  part,
  children,
}: Readonly<{ part: DiffPart; children?: ReactNode }>) {
  const content =
    children ??
    (isMarked(part) ? (
      <Revealed text={part.value} allSpaces={onlyBlanks(part.value)} />
    ) : (
      part.value
    ));
  if (part.added) {
    return (
      <ins className={styles.added}>
        <span className={styles.srOnly}>ajouté : </span>
        {content}
      </ins>
    );
  }
  if (part.removed) {
    return (
      <del className={styles.removed}>
        <span className={styles.srOnly}>retiré : </span>
        {content}
      </del>
    );
  }
  return <>{content}</>;
}

function Words({ parts }: Readonly<{ parts: readonly DiffPart[] }>) {
  return (
    <p className={styles.words}>
      {parts.map((part, index) => (
        <Change key={index} part={part} />
      ))}
    </p>
  );
}

const GUTTER: Record<BodyLine["kind"], string> = {
  added: "+",
  removed: "-",
  unchanged: " ",
};

function Line({ line }: Readonly<{ line: BodyLine }>) {
  const part = {
    value: line.text,
    added: line.kind === "added",
    removed: line.kind === "removed",
  };
  // Sur une ligne ajoutee ou retiree, les blancs de fin sont montres : une
  // ligne qui ne differe que par eux ne parait pas identique.
  const [text, trailing] = splitTrailingBlanks(line.text);
  return (
    <div className={styles.line} data-line={line.kind}>
      <span className={styles.gutter} aria-hidden="true">
        {GUTTER[line.kind]}
      </span>
      <span className={styles.text}>
        {isMarked(part) ? (
          <Change part={part}>
            <Revealed text={text} />
            <Revealed text={trailing} allSpaces />
          </Change>
        ) : (
          line.text
        )}
      </span>
    </div>
  );
}

function Body({ parts }: Readonly<{ parts: readonly DiffPart[] }>) {
  return (
    <div className={styles.body}>
      {bodySegments(bodyLines(parts)).map((segment, index) =>
        segment.kind === "lines" ? (
          segment.lines.map((line, at) => (
            <Line key={`${index}-${at}`} line={line} />
          ))
        ) : (
          <details key={index} className={styles.fold}>
            <summary className={styles.summary}>
              {unchangedLinesLabel(segment.lines.length)}
            </summary>
            {segment.lines.map((line, at) => (
              <Line key={at} line={line} />
            ))}
          </details>
        ),
      )}
    </div>
  );
}

function Thumbnail({
  caption,
  side,
}: Readonly<{ caption: string; side: CoverSide }>) {
  return (
    <figure className={styles.figure}>
      <figcaption className={styles.caption}>{caption}</figcaption>
      {side === null ? (
        <p className={styles.none}>{NO_IMAGE}</p>
      ) : side.url === null ? (
        <p className={styles.none}>{MISSING_IMAGE}</p>
      ) : (
        // eslint-disable-next-line @next/next/no-img-element -- miniature servie par /media, dimensions inconnues
        <img src={side.url} alt={side.alt} className={styles.thumbnail} />
      )}
    </figure>
  );
}

function Cover({
  cover,
}: Readonly<{ cover: NonNullable<AnyFieldDiff["cover"]> }>) {
  return (
    <div className={styles.covers}>
      <Thumbnail caption="Image actuelle" side={cover.before} />
      <Thumbnail caption="Image proposée" side={cover.after} />
    </div>
  );
}

function ChangedField({
  field,
  idPrefix,
  headingLevel,
}: Readonly<{ field: AnyFieldDiff; idPrefix: string; headingLevel: 3 | 4 }>) {
  const id = `${idPrefix}${field.field.replace(/[^A-Za-z0-9_-]/g, "-")}`;
  const Heading = headingLevel === 3 ? "h3" : "h4";
  return (
    <section className={styles.field} aria-labelledby={id}>
      <Heading id={id} className={styles.label}>
        {field.label}
      </Heading>
      {field.cover ? (
        <Cover cover={field.cover} />
      ) : field.format === "markdown" ? (
        <Body parts={field.parts ?? []} />
      ) : (
        <Words parts={field.parts ?? []} />
      )}
    </section>
  );
}

function UnchangedValue({ field }: Readonly<{ field: AnyFieldDiff }>) {
  if (field.cover) {
    return field.cover.after === null ? (
      <>{NO_IMAGE}</>
    ) : field.cover.after.url === null ? (
      <>{MISSING_IMAGE}</>
    ) : (
      // eslint-disable-next-line @next/next/no-img-element -- miniature servie par /media, dimensions inconnues
      <img
        src={field.cover.after.url}
        alt={field.cover.after.alt}
        className={styles.thumbnail}
      />
    );
  }
  const value = (field.parts ?? []).map((part) => part.value).join("");
  return value === "" ? (
    <span className={styles.empty}>{EMPTY}</span>
  ) : (
    <span className={styles.plain}>{value}</span>
  );
}

/**
 * Comparaison de la revision avec le contenu en ligne : les champs modifies
 * d'abord (titre de niveau 3 = libelle du formulaire), puis les champs
 * inchanges replies dans un `<details>`.
 */
export function RevisionDiff({
  fields,
  idPrefix = "diff-",
  headingLevel = 3,
}: Readonly<{
  /** Champs compares (`diffContent`, `diffFields`) : libelle et forme inclus. */
  fields: readonly AnyFieldDiff[];
  /** Prefixe des `id` de titres : unique quand plusieurs comparaisons partagent la page. */
  idPrefix?: string;
  headingLevel?: 3 | 4;
}>) {
  const changed = fields.filter((field) => field.kind === "changed");
  const unchanged = fields.filter((field) => field.kind === "unchanged");

  return (
    <div className={styles.diff}>
      {changed.map((field) => (
        <ChangedField
          key={field.field}
          field={field}
          idPrefix={idPrefix}
          headingLevel={headingLevel}
        />
      ))}
      {unchanged.length > 0 ? (
        <details className={styles.unchanged}>
          <summary className={styles.summary}>
            Champs inchangés ({unchanged.length})
          </summary>
          <dl className={styles.list}>
            {unchanged.map((field) => (
              <div key={field.field} className={styles.item}>
                <dt className={styles.label}>{field.label}</dt>
                <dd className={styles.value}>
                  <UnchangedValue field={field} />
                </dd>
              </div>
            ))}
          </dl>
        </details>
      ) : null}
    </div>
  );
}
