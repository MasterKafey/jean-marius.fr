import type { Block, CaseStudyOption } from "../types";
import { CaseStudyHighlightForm } from "./CaseStudyHighlightForm";
import { ChecklistForm } from "./ChecklistForm";
import { CtaForm } from "./CtaForm";
import { FaqForm } from "./FaqForm";
import { HeroForm } from "./HeroForm";
import { KeyFiguresForm } from "./KeyFiguresForm";
import { ReferencesForm } from "./ReferencesForm";
import { ReviewsForm } from "./ReviewsForm";
import { RichTextForm } from "./RichTextForm";
import { StepsForm } from "./StepsForm";

/** Formulaire du type de bloc. */
export function BlockForm({
  block,
  caseStudies,
}: Readonly<{ block: Block; caseStudies: readonly CaseStudyOption[] }>) {
  switch (block.type) {
    case "hero":
      return <HeroForm block={block} />;
    case "rich_text":
      return <RichTextForm block={block} />;
    case "steps":
      return <StepsForm block={block} />;
    case "case_study_highlight":
      return <CaseStudyHighlightForm block={block} caseStudies={caseStudies} />;
    case "checklist":
      return <ChecklistForm block={block} />;
    case "references":
      return <ReferencesForm block={block} caseStudies={caseStudies} />;
    case "reviews":
      return <ReviewsForm block={block} />;
    case "faq":
      return <FaqForm block={block} />;
    case "cta":
      return <CtaForm block={block} />;
    case "key_figures":
      return <KeyFiguresForm block={block} />;
  }
}
