import { describe, expect, it } from "vitest";
import { reviewContent, toReviewValues, truncateReviewText } from "./fields";
import { REVIEW_CONTENT } from "./fixtures";

function form(values: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(values)) data.set(key, value);
  return data;
}

describe("truncateReviewText", () => {
  it("keeps a short text as is", () => {
    expect(truncateReviewText("Très bien.")).toBe("Très bien.");
    expect(truncateReviewText("a".repeat(160))).toBe("a".repeat(160));
  });

  it("cuts at 160 characters on a word boundary with an ellipsis", () => {
    const long = `${"mot ".repeat(60)}fin`;
    const result = truncateReviewText(long);
    expect(result.endsWith("…")).toBe(true);
    expect(result.length).toBeLessThanOrEqual(161);
    expect(result).toBe(`${"mot ".repeat(39)}mot…`);
  });

  it("cuts a long word without spaces at 160", () => {
    expect(truncateReviewText("a".repeat(200))).toBe(`${"a".repeat(160)}…`);
  });
});

describe("review values", () => {
  it("round-trips an unchanged review", () => {
    const values = toReviewValues(REVIEW_CONTENT);
    expect(reviewContent(form(values))).toEqual(REVIEW_CONTENT);
  });

  it("round-trips a review without optional fields", () => {
    const content = {
      ...REVIEW_CONTENT,
      authorRole: null,
      rating: null,
      receivedOn: null,
    };
    expect(reviewContent(form(toReviewValues(content)))).toEqual(content);
  });
});
