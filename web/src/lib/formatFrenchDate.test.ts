import { describe, expect, it } from "vitest";
import { formatFrenchDate } from "./formatFrenchDate";

describe("formatFrenchDate", () => {
  it("formatDate uses 1er for the first of the month", () => {
    expect(formatFrenchDate("2026-05-01")).toBe("1er mai 2026");
    expect(formatFrenchDate("2026-05-01T10:00:00+02:00")).toBe("1er mai 2026");
  });

  it("formats a calendar day without padding", () => {
    expect(formatFrenchDate("2026-04-18")).toBe("18 avril 2026");
    expect(formatFrenchDate("2026-04-02")).toBe("2 avril 2026");
  });

  it("uses the Europe/Paris day of an instant", () => {
    // 23:30 UTC le 17 avril = 01:30 le 18 a Paris (UTC+2).
    expect(formatFrenchDate("2026-04-17T23:30:00Z")).toBe("18 avril 2026");
    expect(formatFrenchDate(new Date("2026-04-30T22:30:00Z"))).toBe(
      "1er mai 2026",
    );
  });
});
