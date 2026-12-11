import { beforeEach, describe, expect, it, vi } from "vitest";
import { getPage } from "./getPage";

const body = {
  key: "offre",
  seoTitle: null,
  description: "L'offre.",
  blocks: [],
};

function json(data: unknown, status = 200): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

describe("getPage", () => {
  beforeEach(() => {
    vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  });

  it("returns the page on a 200 response, read without cache", async () => {
    const fetchMock = vi.fn<(request: Request) => Promise<Response>>(async () =>
      json(body),
    );
    vi.stubGlobal("fetch", fetchMock);

    await expect(getPage("offre")).resolves.toEqual(body);
    const request = fetchMock.mock.calls[0]?.[0];
    expect(request?.url).toBe("http://api.test:8080/api/pages/offre");
    expect(request?.cache).toBe("no-store");
  });

  it.each([
    ["a 404", () => json({ error: "not_found" }, 404)],
    ["a 500", () => new Response("boom", { status: 500 })],
    ["a body without blocks", () => json({ ...body, blocks: null })],
  ])("returns null and logs on %s", async (_label, respond) => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => respond()),
    );

    await expect(getPage("offre")).resolves.toBeNull();
    expect(error).toHaveBeenCalled();
  });

  it("returns null when the API is unreachable", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {});
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new TypeError("fetch failed");
      }),
    );

    await expect(getPage("offre")).resolves.toBeNull();
  });

  it("gives up after 2 seconds", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {});
    const timeout = vi
      .spyOn(AbortSignal, "timeout")
      .mockImplementation(() =>
        AbortSignal.abort(new DOMException("timed out", "TimeoutError")),
      );
    vi.stubGlobal(
      "fetch",
      vi.fn(async (request: Request) => {
        throw request.signal.reason;
      }),
    );

    await expect(getPage("offre")).resolves.toBeNull();
    expect(timeout).toHaveBeenCalledWith(2000);
  });
});
