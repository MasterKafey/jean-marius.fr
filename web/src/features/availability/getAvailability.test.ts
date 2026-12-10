import { beforeEach, describe, expect, it, vi } from "vitest";
import { getAvailability } from "./getAvailability";

const body = {
  status: "available",
  effectiveStatus: "available",
  availableFrom: null,
  message: null,
  updatedAt: "2026-12-10T10:00:00+00:00",
};

function okResponse(): Response {
  return new Response(JSON.stringify(body), {
    status: 200,
    headers: { "Content-Type": "application/json" },
  });
}

describe("getAvailability", () => {
  beforeEach(() => {
    vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  });

  it("returns the availability on a 200 response", async () => {
    const fetchMock = vi.fn(async () => okResponse());
    vi.stubGlobal("fetch", fetchMock);

    await expect(getAvailability()).resolves.toEqual(body);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it("returns null and logs once when fetch rejects", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new TypeError("fetch failed");
      }),
    );

    await expect(getAvailability()).resolves.toBeNull();
    expect(error).toHaveBeenCalledTimes(1);
  });

  it("returns null and logs once when the API answers 500", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => new Response("boom", { status: 500 })),
    );

    await expect(getAvailability()).resolves.toBeNull();
    expect(error).toHaveBeenCalledTimes(1);
  });

  it("returns null and logs once when API_INTERNAL_URL is unset", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    vi.stubEnv("API_INTERNAL_URL", "");
    vi.stubGlobal("fetch", vi.fn());

    await expect(getAvailability()).resolves.toBeNull();
    expect(error).toHaveBeenCalledTimes(1);
  });

  it("asks Next to cache for 60 seconds with the availability tag", async () => {
    const fetchMock = vi.fn<(request: Request) => Promise<Response>>(async () =>
      okResponse(),
    );
    vi.stubGlobal("fetch", fetchMock);

    await getAvailability();

    // openapi-fetch copie les options inconnues (`next`) sur la Request ;
    // le fetch patche de Next les relit a cet endroit (patch-fetch.js).
    const request = fetchMock.mock.calls[0]?.[0] as
      (Request & { next?: unknown }) | undefined;
    expect(request?.next).toEqual({ revalidate: 60, tags: ["availability"] });
  });
});
