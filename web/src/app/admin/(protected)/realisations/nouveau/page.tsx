import { requireSession } from "@/features/auth/requireSession";
import { CaseStudyForm } from "@/features/portfolio-admin/CaseStudyForm";
import { EMPTY_CASE_STUDY_VALUES } from "@/features/portfolio-admin/fields";

export default async function NewCaseStudyPage() {
  const session = await requireSession("/admin/realisations/nouveau");

  return (
    <>
      <h1>Nouvelle étude de cas</h1>
      <CaseStudyForm
        caseStudy={null}
        role={session.role}
        initial={EMPTY_CASE_STUDY_VALUES}
      />
    </>
  );
}
