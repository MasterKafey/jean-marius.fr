import type { BlockOf } from "../types";
import { ItemList, TextInput } from "./fields";

export function FaqForm({ block }: Readonly<{ block: BlockOf<"faq"> }>) {
  return (
    <>
      <TextInput path="title" defaultValue={block.title} max={120} />
      <ItemList
        path="items"
        items={block.items}
        max={20}
        empty={{ question: "", answer: "" }}
      >
        {(item, at) => (
          <>
            <TextInput
              path={`${at}.question`}
              defaultValue={item.question}
              max={200}
            />
            <TextInput
              path={`${at}.answer`}
              defaultValue={item.answer}
              max={2000}
            />
          </>
        )}
      </ItemList>
    </>
  );
}
