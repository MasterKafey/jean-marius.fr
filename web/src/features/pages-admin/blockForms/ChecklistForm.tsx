import type { BlockOf } from "../types";
import { ItemList, TextInput } from "./fields";

export function ChecklistForm({
  block,
}: Readonly<{ block: BlockOf<"checklist"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={80} />
      <ItemList path="items" items={block.items} max={8} empty="">
        {(item, at) => <TextInput path={at} defaultValue={item} max={120} />}
      </ItemList>
      <TextInput path="footnote" defaultValue={block.footnote} max={200} />
    </>
  );
}
