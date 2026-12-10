import { describe, expect, it } from "vitest";
import { fromIso, toIso } from "./parisDateTime";

describe("parisDateTime", () => {
  it("parisDateTime round-trips 2027-03-28T02:30 and 2027-10-31T02:30 correctly", () => {
    // Passage a l'heure d'ete : 02:00 -> 03:00, 02:30 n'existe pas a Paris.
    expect(toIso("2027-03-28T02:30")).toBeNull();
    expect(toIso("2027-03-28T01:59")).toBe("2027-03-28T01:59:00+01:00");
    expect(toIso("2027-03-28T03:00")).toBe("2027-03-28T03:00:00+02:00");

    // Retour a l'heure d'hiver : 02:30 existe deux fois, on prend la premiere (+02:00).
    expect(toIso("2027-10-31T02:30")).toBe("2027-10-31T02:30:00+02:00");
    expect(fromIso("2027-10-31T02:30:00+02:00")).toBe("2027-10-31T02:30");
    // La seconde occurrence, lue depuis l'API, s'affiche aussi 02:30.
    expect(fromIso("2027-10-31T02:30:00+01:00")).toBe("2027-10-31T02:30");
    expect(fromIso("2027-10-31T01:30:00Z")).toBe("2027-10-31T02:30");
  });

  it.each([
    ["2027-01-05T09:00", "2027-01-05T09:00:00+01:00"],
    ["2027-07-14T23:45", "2027-07-14T23:45:00+02:00"],
    ["2027-12-31T23:59", "2027-12-31T23:59:00+01:00"],
    ["2027-03-28T01:00", "2027-03-28T01:00:00+01:00"],
    ["2027-10-31T03:00", "2027-10-31T03:00:00+01:00"],
    ["2027-07-14T23:45:30", "2027-07-14T23:45:30+02:00"],
  ])("converts %s to %s and back", (local, iso) => {
    expect(toIso(local)).toBe(iso);
    expect(fromIso(iso)).toBe(local.slice(0, 16));
  });

  it("gives the same instant as the API's UTC rendering", () => {
    const iso = toIso("2027-07-14T23:45");
    expect(new Date(iso ?? "").toISOString()).toBe("2027-07-14T21:45:00.000Z");
  });

  it.each([
    "",
    "2027-02-30T10:00",
    "2027-13-01T10:00",
    "2027-01-01T24:00",
    "2027-01-01T10:60",
    "2027-01-01",
    "2027-01-01T10:00+01:00",
    "n'importe quoi",
  ])("refuses %j", (local) => {
    expect(toIso(local)).toBeNull();
  });

  it("returns an empty value for a missing or unreadable date", () => {
    expect(fromIso(null)).toBe("");
    expect(fromIso("pas une date")).toBe("");
  });
});
