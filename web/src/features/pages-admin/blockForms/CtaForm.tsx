import type { BlockOf } from "../types";
import { Checkbox, LinkFields, TextInput } from "./fields";

export function CtaForm({ block }: Readonly<{ block: BlockOf<"cta"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <TextInput path="text" defaultValue={block.text} max={600} />
      <LinkFields path="button" defaultValue={block.button} />
      <LinkFields path="secondary" defaultValue={block.secondary} />
      <Checkbox
        path="showAvailability"
        defaultChecked={block.showAvailability}
      />
    </>
  );
}
