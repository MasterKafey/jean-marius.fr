import { beforeEach, describe, expect, it, vi } from "vitest";
import { getFormToken } from "./formToken";

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("getFormToken", () => {
  it("reads a fresh token, never from a cache", async () => {
    const fetchMock = vi.fn<(request: Request) => Promise<Response>>(
      async () =>
        new Response(JSON.stringify({ token: "1797076800.sig" }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }),
    );
    vi.stubGlobal("fetch", fetchMock);

    await expect(getFormToken()).resolves.toBe("1797076800.sig");
    const request = fetchMock.mock.calls[0]?.[0];
    expect(request?.url).toBe("http://api.test:8080/api/contact/form-token");
    expect(request?.cache).toBe("no-store");
  });

  it("returns null when the API is down or answers oddly", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new TypeError("fetch failed");
      }),
    );
    await expect(getFormToken()).resolves.toBeNull();

    vi.stubGlobal(
      "fetch",
      vi.fn(async () => new Response("boom", { status: 500 })),
    );
    await expect(getFormToken()).resolves.toBeNull();

    vi.stubGlobal(
      "fetch",
      vi.fn(
        async () =>
          new Response(JSON.stringify({ token: "" }), {
            status: 200,
            headers: { "Content-Type": "application/json" },
          }),
      ),
    );
    await expect(getFormToken()).resolves.toBeNull();
  });

  it("waits up to 5 s, its own budget, without retrying", async () => {
    const timeout = vi.spyOn(AbortSignal, "timeout");
    const fetchMock = vi.fn(async () => {
      throw new DOMException("The operation timed out.", "TimeoutError");
    });
    vi.stubGlobal("fetch", fetchMock);

    await expect(getFormToken()).resolves.toBeNull();
    expect(timeout).toHaveBeenCalledWith(5000);
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});
