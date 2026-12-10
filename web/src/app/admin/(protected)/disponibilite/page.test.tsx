// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { publicApi } from "@/lib/api/client";
import AvailabilityPage from "./page";

vi.mock("@/features/auth/requireSession", () => ({
  requireSession: vi.fn(async () => ({
    token: "t",
    role: "owner",
    email: "j@x.test",
  })),
}));
vi.mock("@/lib/api/client", () => ({ publicApi: { GET: vi.fn() } }));
vi.mock("@/features/availability/AvailabilityForm", () => ({
  AvailabilityForm: ({ initial }: { initial: { status: string } }) => (
    <form aria-label="stub">{initial.status}</form>
  ),
}));

const RELOAD_MESSAGE =
  "Impossible de lire la disponibilité actuelle, réessayez.";

function ok(data: unknown) {
  return { data, response: new Response(null, { status: 200 }) };
}

beforeEach(() => {
  vi.spyOn(console, "error").mockImplementation(() => {});
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

describe("AvailabilityPage", () => {
  it("prefills the form from a fresh, time-bounded read", async () => {
    const timeout = vi.spyOn(AbortSignal, "timeout");
    vi.mocked(publicApi.GET).mockResolvedValue(
      ok({
        status: "on_mission",
        effectiveStatus: "on_mission",
        availableFrom: null,
        message: null,
        updatedAt: "2026-12-10T10:00:00+00:00",
      }) as never,
    );

    render(await AvailabilityPage());

    expect(screen.getByLabelText("stub")).toHaveTextContent("on_mission");
    expect(screen.queryByRole("alert")).toBeNull();
    expect(publicApi.GET).toHaveBeenCalledWith(
      "/api/availability",
      expect.objectContaining({
        cache: "no-store",
        signal: expect.any(AbortSignal),
      }),
    );
    expect(timeout).toHaveBeenCalledWith(2000);
  });

  it.each([
    [
      "a non-2xx answer",
      () =>
        vi.mocked(publicApi.GET).mockResolvedValue({
          data: undefined,
          response: new Response("boom", { status: 500 }),
        } as never),
    ],
    [
      "a network error",
      () =>
        vi
          .mocked(publicApi.GET)
          .mockRejectedValue(new TypeError("fetch failed")),
    ],
    [
      "a timeout",
      () =>
        vi
          .mocked(publicApi.GET)
          .mockRejectedValue(new DOMException("timed out", "TimeoutError")),
    ],
  ])("shows an alert and no form after %s", async (_name, arrange) => {
    arrange();

    render(await AvailabilityPage());

    expect(screen.getByRole("alert")).toHaveTextContent(RELOAD_MESSAGE);
    expect(screen.queryByLabelText("stub")).toBeNull();
    expect(screen.getByRole("link", { name: /recharger/i })).toHaveAttribute(
      "href",
      "/admin/disponibilite",
    );
    expect(console.error).toHaveBeenCalledTimes(1);
  });
});
