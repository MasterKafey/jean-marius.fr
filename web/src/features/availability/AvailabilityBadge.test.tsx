// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AvailabilityBadge } from "./AvailabilityBadge";
import { getAvailability, type AvailabilityView } from "./getAvailability";

vi.mock("next/server", () => ({ connection: vi.fn(async () => {}) }));
vi.mock("./getAvailability", () => ({ getAvailability: vi.fn() }));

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

afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

describe("AvailabilityBadge", () => {
  it("badge renders nothing and no labelled region when API is down", async () => {
    vi.mocked(getAvailability).mockResolvedValue(null);
    for (const compact of [false, true]) {
      const { container } = render(await AvailabilityBadge({ compact }));
      expect(container).toBeEmptyDOMElement();
      expect(container.querySelector("[aria-label], section")).toBeNull();
      cleanup();
    }
  });

  it("badge variant class matches status", async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2026-12-11T10:00:00Z"));
    const cases = [
      [view({}), /variantOk/],
      [
        view({
          status: "available_from",
          effectiveStatus: "available_from",
          availableFrom: "2027-01-05",
        }),
        /variantWarn/,
      ],
      [
        view({ status: "on_mission", effectiveStatus: "on_mission" }),
        /variantNeutral/,
      ],
    ] as const;
    for (const [availability, variant] of cases) {
      for (const compact of [false, true]) {
        vi.mocked(getAvailability).mockResolvedValue(availability);
        const { container } = render(await AvailabilityBadge({ compact }));
        expect(container.querySelector("[data-status]")?.className).toMatch(
          variant,
        );
        cleanup();
      }
    }
  });

  it("renders the label only, without the message, in compact form", async () => {
    vi.mocked(getAvailability).mockResolvedValue(
      view({ effectiveStatus: "on_mission", message: "Reprise en mars." }),
    );
    const { getByText, queryByText } = render(
      await AvailabilityBadge({ compact: true }),
    );
    expect(getByText("En mission")).toBeInTheDocument();
    expect(queryByText("Reprise en mars.")).toBeNull();
  });

  it("renders the label with its status attribute", async () => {
    vi.mocked(getAvailability).mockResolvedValue(view({}));
    const { getByText, container } = render(await AvailabilityBadge());
    expect(getByText("Disponible")).toBeInTheDocument();
    expect(container.querySelector("[data-status]")).toHaveAttribute(
      "data-status",
      "available",
    );
  });

  it("renders the message when present", async () => {
    vi.mocked(getAvailability).mockResolvedValue(
      view({ effectiveStatus: "on_mission", message: "Reprise en mars." }),
    );
    const { getByText, container } = render(await AvailabilityBadge());
    expect(getByText("En mission")).toBeInTheDocument();
    expect(getByText("Reprise en mars.")).toBeInTheDocument();
    expect(container.querySelector("[data-status]")).toHaveAttribute(
      "data-status",
      "on_mission",
    );
  });

  it("renders no message element when there is none", async () => {
    vi.mocked(getAvailability).mockResolvedValue(view({}));
    const { container } = render(await AvailabilityBadge());
    expect(container.querySelectorAll("p, span")).toHaveLength(1);
  });

  it("derives Disponible when the date is reached but the data is stale", async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2027-01-04T23:00:00Z")); // 00:00 Paris, le jour J
    vi.mocked(getAvailability).mockResolvedValue(
      view({
        status: "available_from",
        effectiveStatus: "available_from",
        availableFrom: "2027-01-05",
      }),
    );
    const { getByText, container } = render(await AvailabilityBadge());
    expect(getByText("Disponible")).toBeInTheDocument();
    expect(container.querySelector("[data-status]")).toHaveAttribute(
      "data-status",
      "available",
    );
  });
});
