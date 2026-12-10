import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { fromIso, toIso } from "./parisDateTime";

/**
 * Le meme comportement quel que soit le fuseau du serveur. Node relit
 * `process.env.TZ` a chaque affectation : on bascule ce fichier (isole dans
 * son propre worker par Vitest) sur des fuseaux non UTC, et on verifie que le
 * changement est bien effectif avant de tester.
 */
const ORIGINAL_TZ = process.env.TZ;

afterAll(() => {
  if (ORIGINAL_TZ === undefined) {
    delete process.env.TZ;
  } else {
    process.env.TZ = ORIGINAL_TZ;
  }
});

describe.each(["America/New_York", "Asia/Tokyo", "Europe/Paris"])(
  "parisDateTime with TZ=%s",
  (zone) => {
    beforeAll(() => {
      process.env.TZ = zone;
    });

    it("runs under that zone", () => {
      const expected = {
        "America/New_York": 300,
        "Asia/Tokyo": -540,
        "Europe/Paris": -60,
      }[zone];
      expect(new Date(2027, 0, 15, 12).getTimezoneOffset()).toBe(expected);
    });

    it("keeps the DST edges and round-trips", () => {
      expect(toIso("2027-03-28T02:30")).toBeNull();
      expect(toIso("2027-10-31T02:30")).toBe("2027-10-31T02:30:00+02:00");
      expect(toIso("2027-01-05T09:00")).toBe("2027-01-05T09:00:00+01:00");
      expect(fromIso("2027-07-14T23:45:00+02:00")).toBe("2027-07-14T23:45");
      expect(fromIso("2027-10-31T01:30:00Z")).toBe("2027-10-31T02:30");
    });
  },
);
