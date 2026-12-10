import { describe, expect, it } from "vitest";
import { tomorrowInParis } from "./tomorrowInParis";

describe("tomorrowInParis", () => {
  it("uses the Paris calendar day, not the UTC one", () => {
    // 2026-12-10 23:30 UTC is already 2026-12-11 in Paris.
    expect(tomorrowInParis(new Date("2026-12-10T23:30:00Z"))).toBe(
      "2026-12-12",
    );
    expect(tomorrowInParis(new Date("2026-12-10T10:00:00Z"))).toBe(
      "2026-12-11",
    );
  });

  it("rolls over month and year", () => {
    expect(tomorrowInParis(new Date("2026-12-31T10:00:00Z"))).toBe(
      "2027-01-01",
    );
  });
});
