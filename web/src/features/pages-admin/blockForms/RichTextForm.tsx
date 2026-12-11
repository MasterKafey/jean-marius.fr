import type { BlockOf } from "../types";
import { TextInput } from "./fields";

export function RichTextForm({
  block,
}: Readonly<{ block: BlockOf<"rich_text"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <TextInput path="body" defaultValue={block.body} max={20000} />
    </>
  );
}
