import type { BlockOf } from "../types";
import { LinkFields, TextInput } from "./fields";
import { PortraitField } from "./PortraitField";

export function HeroForm({ block }: Readonly<{ block: BlockOf<"hero"> }>) {
  return (
    <>
      <TextInput path="eyebrow" defaultValue={block.eyebrow} max={80} />
      <TextInput path="title" defaultValue={block.title} max={160} />
      <TextInput path="lead" defaultValue={block.lead} max={400} multiline />
      <LinkFields path="primaryCta" defaultValue={block.primaryCta} />
      <LinkFields path="secondaryCta" defaultValue={block.secondaryCta} />
      <PortraitField defaultValue={block.portrait} />
      <TextInput path="bio" defaultValue={block.bio} max={300} />
    </>
  );
}
