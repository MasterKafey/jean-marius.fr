import type { BlockOf } from "../types";
import { NumberInput, TextInput } from "./fields";

export function ReviewsForm({
  block,
}: Readonly<{ block: BlockOf<"reviews"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <NumberInput path="max" defaultValue={block.max} min={1} max={6} />
    </>
  );
}
