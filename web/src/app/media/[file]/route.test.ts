import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { GET } from "./route";

const FILE = `${"0123456789abcdef".repeat(2)}.png`;

function call(file: string, headers: Record<string, string> = {}) {
  return GET(new Request(`http://localhost/media/${file}`, { headers }), {
    params: Promise.resolve({ file }),
  });
}

describe("GET /media/[file]", () => {
  const fetchMock = vi.fn();

  beforeEach(() => {
    vi.stubEnv("API_INTERNAL_URL", "http://api:8080");
    vi.stubGlobal("fetch", fetchMock);
    vi.spyOn(console, "error").mockImplementation(() => {});
  });

  afterEach(() => {
    fetchMock.mockReset();
  });

  it.each([
    "..",
    "../../etc/passwd",
    "..%2F..%2Fetc%2Fpasswd",
    "abc.png",
    `${"A".repeat(32)}.png`,
    `${"a".repeat(32)}.svg`,
    `${"a".repeat(32)}.gif`,
    "a".repeat(32),
    `${"a".repeat(33)}.png`,
    `${"a".repeat(32)}.png\n`,
    `${"a".repeat(32)}.png/..`,
    "",
  ])("rejects path traversal names: %j", async (file) => {
    const response = await call(file);

    expect(response.status).toBe(404);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it.each(["jpg", "png", "webp"])("accepts a .%s name", async (extension) => {
    fetchMock.mockResolvedValue(new Response("img", { status: 200 }));

    const response = await call(`${"b".repeat(32)}.${extension}`);

    expect(response.status).toBe(200);
  });

  it("proxies cache headers and streams the body", async () => {
    fetchMock.mockResolvedValue(
      new Response("PNGBYTES", {
        status: 200,
        headers: {
          "Content-Type": "image/png",
          "Cache-Control": "public, max-age=31536000, immutable",
          ETag: '"0123456789abcdef0123456789abcdef"',
          "Last-Modified": "Thu, 10 Dec 2026 12:00:00 GMT",
          "X-Content-Type-Options": "nosniff",
          "Content-Security-Policy": "default-src 'none'; sandbox",
          "Set-Cookie": "leak=1",
          "X-Powered-By": "api",
        },
      }),
    );

    const response = await call(FILE);

    expect(response.status).toBe(200);
    expect(response.headers.get("Content-Type")).toBe("image/png");
    expect(response.headers.get("Cache-Control")).toBe(
      "public, max-age=31536000, immutable",
    );
    expect(response.headers.get("ETag")).toBe(
      '"0123456789abcdef0123456789abcdef"',
    );
    expect(response.headers.get("Last-Modified")).toBe(
      "Thu, 10 Dec 2026 12:00:00 GMT",
    );
    expect(response.headers.get("X-Content-Type-Options")).toBe("nosniff");
    expect(response.headers.get("Content-Security-Policy")).toBe(
      "default-src 'none'; sandbox",
    );
    expect(response.headers.get("Set-Cookie")).toBeNull();
    expect(response.headers.get("X-Powered-By")).toBeNull();
    expect(await response.text()).toBe("PNGBYTES");
  });

  it("calls the internal API without the Next data cache", async () => {
    fetchMock.mockResolvedValue(new Response("x", { status: 200 }));

    await call(FILE);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe(`http://api:8080/api/media/${FILE}`);
    expect(init.cache).toBe("no-store");
  });

  describe("timeout", () => {
    beforeEach(() => {
      vi.useFakeTimers();
    });
    afterEach(() => {
      vi.useRealTimers();
    });

    it("answers 502 when the API sends no headers within 5 s", async () => {
      fetchMock.mockImplementation(
        (_url: string, init: RequestInit) =>
          new Promise((_resolve, reject) => {
            init.signal?.addEventListener("abort", () =>
              reject(new DOMException("aborted", "AbortError")),
            );
          }),
      );

      const pending = call(FILE);
      await vi.advanceTimersByTimeAsync(4999);
      const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
      expect(init.signal?.aborted).toBe(false);
      await vi.advanceTimersByTimeAsync(2);

      const response = await pending;
      expect(response.status).toBe(502);
    });

    it("lets a slow client read the body long after the 5 s header deadline", async () => {
      let signal: AbortSignal | undefined;
      fetchMock.mockImplementation(async (_url: string, init: RequestInit) => {
        signal = init.signal ?? undefined;
        return new Response("PNGBYTES", { status: 200 });
      });

      const response = await call(FILE);
      await vi.advanceTimersByTimeAsync(60_000);

      expect(signal?.aborted).toBe(false);
      expect(await response.text()).toBe("PNGBYTES");
    });
  });

  it("forwards If-None-Match so that a 304 reaches the browser", async () => {
    fetchMock.mockResolvedValue(
      new Response(null, { status: 304, headers: { ETag: '"abc"' } }),
    );

    const response = await call(FILE, { "If-None-Match": '"abc"' });

    const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(new Headers(init.headers).get("If-None-Match")).toBe('"abc"');
    expect(response.status).toBe(304);
    expect(response.headers.get("ETag")).toBe('"abc"');
    expect(await response.text()).toBe("");
  });

  it("does not send If-None-Match when the browser has none", async () => {
    fetchMock.mockResolvedValue(new Response("x", { status: 200 }));

    await call(FILE);

    const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(new Headers(init.headers).has("If-None-Match")).toBe(false);
  });

  it("answers 404 when the API has no such file", async () => {
    fetchMock.mockResolvedValue(
      new Response('{"error":"not_found"}', {
        status: 404,
        headers: { "Content-Type": "application/json" },
      }),
    );

    const response = await call(FILE);

    expect(response.status).toBe(404);
    expect(response.headers.get("Cache-Control")).toBe("no-store");
  });

  it("cancels the upstream body on a 404", async () => {
    const cancel = vi.fn(async () => {});
    fetchMock.mockResolvedValue({
      status: 404,
      body: { cancel },
      headers: new Headers(),
    });

    const response = await call(FILE);

    expect(response.status).toBe(404);
    expect(cancel).toHaveBeenCalledTimes(1);
  });

  it.each([500, 502, 503, 401, 403, 400])(
    "answers 502 when the API replies %i",
    async (status) => {
      fetchMock.mockResolvedValue(new Response("boom", { status }));

      const response = await call(FILE);

      expect(response.status).toBe(502);
      expect(response.headers.get("Cache-Control")).toBe("no-store");
    },
  );

  it("answers 502 when the API is unreachable or too slow", async () => {
    fetchMock.mockRejectedValue(new DOMException("timeout", "TimeoutError"));

    const response = await call(FILE);

    expect(response.status).toBe(502);
    expect(console.error).toHaveBeenCalled();
  });

  it("answers 502 when API_INTERNAL_URL is not set", async () => {
    vi.stubEnv("API_INTERNAL_URL", "");

    const response = await call(FILE);

    expect(response.status).toBe(502);
    expect(fetchMock).not.toHaveBeenCalled();
  });
});
