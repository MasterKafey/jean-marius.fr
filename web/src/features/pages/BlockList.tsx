import type { PublicBlock } from "./getPage";
import type { Availability } from "./blocks/AvailabilityLine";
import { CallToAction } from "./blocks/CallToAction";
import { CaseStudyHighlight } from "./blocks/CaseStudyHighlight";
import { Checklist } from "./blocks/Checklist";
import { Faq } from "./blocks/Faq";
import { Hero } from "./blocks/Hero";
import { KeyFigures } from "./blocks/KeyFigures";
import { References } from "./blocks/References";
import { Reviews } from "./blocks/Reviews";
import { RichText } from "./blocks/RichText";
import { Steps } from "./blocks/Steps";

function Block({
  block,
  availability,
}: Readonly<{ block: PublicBlock; availability: Availability | null }>) {
  switch (block.type) {
    case "hero":
      return <Hero block={block} availability={availability} />;
    case "rich_text":
      return <RichText block={block} />;
    case "steps":
      return <Steps block={block} />;
    case "case_study_highlight":
      return <CaseStudyHighlight block={block} />;
    case "checklist":
      return <Checklist block={block} />;
    case "references":
      return <References block={block} />;
    case "reviews":
      return <Reviews block={block} />;
    case "faq":
      return <Faq block={block} />;
    case "cta":
      return <CallToAction block={block} availability={availability} />;
    case "key_figures":
      return <KeyFigures block={block} />;
    default:
      // Type inconnu de ce front (API plus recente) : le bloc est ignore.
      return null;
  }
}

/**
 * Blocs d'une page, un composant par type. Les niveaux de titre sont decides
 * ici, jamais par le contenu : accroche en h1, titre de bloc en h2, titre
 * d'element en h3, Markdown des blocs a partir de h3. Sans accroche, le
 * libelle de la page devient un h1 visuellement masque : toujours un seul h1.
 */
export function BlockList({
  blocks,
  label,
  availability = null,
}: Readonly<{
  blocks: readonly PublicBlock[];
  label: string;
  /** Disponibilite (libelle et statut) : signature de l'accroche, appel a l'action. */
  availability?: Availability | null;
}>) {
  const hasHero = blocks.some((block) => block.type === "hero");
  return (
    <>
      {hasHero ? null : <h1 className="visually-hidden">{label}</h1>}
      {blocks.map((block) => (
        <Block key={block.id} block={block} availability={availability} />
      ))}
    </>
  );
}
