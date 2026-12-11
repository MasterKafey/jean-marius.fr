import type { BlockOf, CaseStudyOption } from "../types";
import {
  CaseStudySelect,
  GroupError,
  ItemList,
  LinkFields,
  TextInput,
} from "./fields";

export function CaseStudyHighlightForm({
  block,
  caseStudies,
}: Readonly<{
  block: BlockOf<"case_study_highlight">;
  caseStudies: readonly CaseStudyOption[];
}>) {
  return (
    <>
      <TextInput path="eyebrow" defaultValue={block.eyebrow} max={40} />
      <CaseStudySelect
        path="caseStudyId"
        defaultValue={block.caseStudyId}
        options={caseStudies}
      />
      <TextInput path="title" defaultValue={block.title} max={120} />
      <TextInput path="intro" defaultValue={block.intro} max={1000} />
      <TextInput path="quote" defaultValue={block.quote} max={300} multiline />
      <TextInput
        path="checklist.title"
        defaultValue={block.checklist?.title}
        max={80}
      />
      <ItemList
        path="checklist.items"
        items={block.checklist?.items ?? []}
        max={8}
        empty=""
      >
        {(item, at) => <TextInput path={at} defaultValue={item} max={120} />}
      </ItemList>
      <TextInput
        path="checklist.footnote"
        defaultValue={block.checklist?.footnote}
        max={200}
      />
      <GroupError path="checklist" />
      <ItemList
        path="links"
        items={block.links}
        max={3}
        empty={{ label: "", href: "" }}
      >
        {(item, at) => <LinkFields path={at} defaultValue={item} />}
      </ItemList>
    </>
  );
}
