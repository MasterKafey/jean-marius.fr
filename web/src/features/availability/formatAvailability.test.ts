import { describe, expect, it } from "vitest";
import {
  effectiveAvailabilityStatus,
  formatAvailability,
} from "./formatAvailability";
import type { AvailabilityView } from "./getAvailability";

function view(partial: Partial<AvailabilityView>): AvailabilityView {
  return {
    status: "available",
    effectiveStatus: "available",
    availableFrom: null,
    message: null,
    updatedAt: "2026-12-10T10:00:00+00:00",
    ...partial,
  };
}

describe("formatAvailability", () => {
  it("returns Disponible when available", () => {
    expect(formatAvailability(view({ effectiveStatus: "available" }))).toBe(
      "Disponible",
    );
  });

  it("returns the French date when available from a date", () => {
    expect(
      formatAvailability(
        view({
          effectiveStatus: "available_from",
          availableFrom: "2027-01-05",
        }),
      ),
    ).toBe("Disponible à partir du 5 janvier 2027");
  });

  it("returns En mission when on mission", () => {
    expect(formatAvailability(view({ effectiveStatus: "on_mission" }))).toBe(
      "En mission",
    );
  });

  it("falls back to Disponible when available_from has no date", () => {
    expect(
      formatAvailability(
        view({ effectiveStatus: "available_from", availableFrom: null }),
      ),
    ).toBe("Disponible");
  });

  it("does not shift the day whatever the process timezone", () => {
    const original = process.env.TZ;
    try {
      for (const tz of ["UTC", "Pacific/Kiritimati", "Pacific/Pago_Pago"]) {
        process.env.TZ = tz;
        expect(
          formatAvailability(
            view({
              effectiveStatus: "available_from",
              availableFrom: "2027-01-05",
            }),
          ),
        ).toBe("Disponible à partir du 5 janvier 2027");
      }
    } finally {
      if (original === undefined) {
        delete process.env.TZ;
      } else {
        process.env.TZ = original;
      }
    }
  });

  it("keeps the date label until 23:59 Paris the day before", () => {
    expect(
      formatAvailability(
        view({
          effectiveStatus: "available_from",
          availableFrom: "2027-01-05",
        }),
        new Date("2027-01-04T22:59:00Z"),
      ),
    ).toBe("Disponible à partir du 5 janvier 2027");
  });

  it("switches to Disponible at 00:00 Paris on the day itself", () => {
    expect(
      formatAvailability(
        view({
          effectiveStatus: "available_from",
          availableFrom: "2027-01-05",
        }),
        new Date("2027-01-04T23:00:00Z"),
      ),
    ).toBe("Disponible");
  });

  it("switches at midnight Paris in summer time too", () => {
    const stale = view({
      effectiveStatus: "available_from",
      availableFrom: "2027-07-14",
    });
    expect(formatAvailability(stale, new Date("2027-07-13T21:59:00Z"))).toBe(
      "Disponible à partir du 14 juillet 2027",
    );
    expect(formatAvailability(stale, new Date("2027-07-13T22:00:00Z"))).toBe(
      "Disponible",
    );
  });

  it("derives Disponible from a stale status field as well", () => {
    expect(
      formatAvailability(
        view({
          status: "available_from",
          effectiveStatus: "available_from",
          availableFrom: "2027-01-05",
        }),
        new Date("2027-02-01T10:00:00Z"),
      ),
    ).toBe("Disponible");
  });

  it("writes 1er for the first day of a month only", () => {
    const first = view({
      effectiveStatus: "available_from",
      availableFrom: "2027-02-01",
    });
    const now = new Date("2027-01-10T10:00:00Z");
    expect(formatAvailability(first, now)).toBe(
      "Disponible à partir du 1er février 2027",
    );
    expect(
      formatAvailability(view({ ...first, availableFrom: "2027-02-02" }), now),
    ).toBe("Disponible à partir du 2 février 2027");
    expect(
      formatAvailability(view({ ...first, availableFrom: "2027-02-11" }), now),
    ).toBe("Disponible à partir du 11 février 2027");
  });
});

describe("effectiveAvailabilityStatus", () => {
  it("passes on_mission and available through", () => {
    const now = new Date("2027-01-10T10:00:00Z");
    expect(
      effectiveAvailabilityStatus(view({ effectiveStatus: "on_mission" }), now),
    ).toBe("on_mission");
    expect(effectiveAvailabilityStatus(view({}), now)).toBe("available");
  });
});
