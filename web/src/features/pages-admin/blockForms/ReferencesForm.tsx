import type { BlockOf, CaseStudyOption } from "../types";
import { CaseStudySelect, ItemList, TextInput } from "./fields";

export function ReferencesForm({
  block,
  caseStudies,
}: Readonly<{
  block: BlockOf<"references">;
  caseStudies: readonly CaseStudyOption[];
}>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <ItemList
        path="items"
        items={block.items}
        max={4}
        empty={{ period: null, title: "", text: "", caseStudyId: null }}
      >
        {(item, at) => (
          <>
            <TextInput
              path={`${at}.period`}
              defaultValue={item.period}
              max={40}
            />
            <TextInput
              path={`${at}.title`}
              defaultValue={item.title}
              max={80}
            />
            <TextInput
              path={`${at}.text`}
              defaultValue={item.text}
              max={300}
              multiline
            />
            <CaseStudySelect
              path={`${at}.caseStudyId`}
              defaultValue={item.caseStudyId}
              options={caseStudies}
              optional
            />
          </>
        )}
      </ItemList>
      <TextInput path="footnote" defaultValue={block.footnote} max={200} />
    </>
  );
}
