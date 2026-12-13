import { describe, expect, it } from "vitest";
import { figureParts, formatFigure, formatLongDate } from "./formatFigure";

const NNBSP = " ";

describe("formatFigure", () => {
  it("groups thousands with a narrow no-break space", () => {
    expect(formatFigure({ value: 1142, unit: null, approximate: false })).toBe(
      `1${NNBSP}142`,
    );
  });

  it("uses a decimal comma and a narrow no-break space before the unit", () => {
    expect(formatFigure({ value: 86.84, unit: "%", approximate: false })).toBe(
      `86,84${NNBSP}%`,
    );
  });

  it("prefixes an approximate value with ≈", () => {
    expect(formatFigure({ value: 170, unit: null, approximate: true })).toBe(
      `≈${NNBSP}170`,
    );
  });

  it("figures never wrap and use narrow no-break spaces", () => {
    const formatted = formatFigure({
      value: 141400,
      unit: "lignes",
      approximate: true,
    });
    expect(formatted).toBe(`≈${NNBSP}141${NNBSP}400${NNBSP}lignes`);
    // Aucune espace secable : aucune occasion de passer a la ligne.
    expect(formatted).not.toMatch(/[ \t\n ]/);
  });

  it("treats an empty unit as no unit", () => {
    expect(formatFigure({ value: 107, unit: "", approximate: false })).toBe(
      "107",
    );
  });
});

describe("figureParts", () => {
  it("keeps the approximate sign with the number and the unit apart", () => {
    expect(
      figureParts({ value: 250000, unit: "requêtes", approximate: true }),
    ).toEqual({ number: `≈${NNBSP}250${NNBSP}000`, unit: "requêtes" });
  });

  it("returns no unit for an empty unit", () => {
    expect(figureParts({ value: 7, unit: "", approximate: false })).toEqual({
      number: "7",
      unit: null,
    });
  });
});

describe("formatLongDate", () => {
  it("formats a calendar day in long French", () => {
    expect(formatLongDate("2025-06-30")).toBe("30 juin 2025");
  });

  it("keeps the calendar day whatever the time zone", () => {
    expect(formatLongDate("2026-01-01")).toBe("1 janvier 2026");
  });
});
