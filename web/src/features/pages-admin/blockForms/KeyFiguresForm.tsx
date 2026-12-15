import type { BlockOf } from "../types";
import { formatFigureValue } from "@/features/portfolio-admin/fields";
import { Checkbox, ItemList, TextInput } from "./fields";

type Row = Omit<BlockOf<"key_figures">["items"][number], "value"> & {
  value: number | null;
};

export function KeyFiguresForm({
  block,
}: Readonly<{ block: BlockOf<"key_figures"> }>) {
  const rows: readonly Row[] = block.items;
  return (
    <>
      <TextInput path="eyebrow" defaultValue={block.eyebrow} max={40} />
      <TextInput path="title" defaultValue={block.title} max={120} />
      <ItemList
        path="items"
        items={rows}
        min={2}
        max={6}
        empty={{ value: null, unit: null, label: "", approximate: false }}
      >
        {(item, at) => (
          <>
            <TextInput
              path={`${at}.value`}
              defaultValue={
                item.value === null ? "" : formatFigureValue(item.value)
              }
              inputMode="decimal"
            />
            <TextInput path={`${at}.unit`} defaultValue={item.unit} max={8} />
            <TextInput
              path={`${at}.label`}
              defaultValue={item.label}
              max={80}
            />
            <Checkbox
              path={`${at}.approximate`}
              defaultChecked={item.approximate}
            />
          </>
        )}
      </ItemList>
      <TextInput path="footnote" defaultValue={block.footnote} max={200} />
    </>
  );
}
