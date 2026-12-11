import { describe, expect, it } from "vitest";
import { isCurrentSection } from "./navigation";

describe("isCurrentSection", () => {
  it("matches the section and its sub-pages, never a mere prefix", () => {
    expect(isCurrentSection("/articles", "/articles")).toBe(true);
    expect(isCurrentSection("/articles/foo", "/articles")).toBe(true);
    expect(isCurrentSection("/articlesx", "/articles")).toBe(false);
    expect(isCurrentSection("/", "/articles")).toBe(false);
    expect(isCurrentSection(null, "/articles")).toBe(false);
  });

  it("matches home exactly", () => {
    expect(isCurrentSection("/", "/")).toBe(true);
    expect(isCurrentSection("/articles", "/")).toBe(false);
  });
});
