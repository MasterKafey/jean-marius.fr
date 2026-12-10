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
  it("renders nothing when the availability is unavailable", async () => {
    vi.mocked(getAvailability).mockResolvedValue(null);
    const { container } = render(await AvailabilityBadge());
    expect(container).toBeEmptyDOMElement();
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
