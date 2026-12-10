import { describe, expect, it } from "vitest";
import { formatAvailability } from "./formatAvailability";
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
});
