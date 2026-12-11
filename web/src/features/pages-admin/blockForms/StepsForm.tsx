import type { BlockOf } from "../types";
import { Checkbox, ItemList, TextInput } from "./fields";

export function StepsForm({ block }: Readonly<{ block: BlockOf<"steps"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <Checkbox path="numbered" defaultChecked={block.numbered} />
      <ItemList
        path="items"
        items={block.items}
        max={6}
        empty={{ label: null, title: "", text: "" }}
      >
        {(item, at) => (
          <>
            <TextInput
              path={`${at}.label`}
              defaultValue={item.label}
              max={40}
            />
            <TextInput
              path={`${at}.title`}
              defaultValue={item.title}
              max={120}
            />
            <TextInput
              path={`${at}.text`}
              defaultValue={item.text}
              max={400}
              multiline
            />
          </>
        )}
      </ItemList>
    </>
  );
}
