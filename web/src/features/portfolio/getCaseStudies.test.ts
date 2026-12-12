import { beforeEach, describe, expect, it, vi } from "vitest";
import { getCaseStudies } from "./getCaseStudies";
import { getCaseStudy } from "./getCaseStudy";

const summary = {
  slug: "a",
  title: "A",
  summary: "s",
  client: null,
  period: null,
  role: null,
  stack: ["PHP"],
  cover: null,
  publishedAt: "2026-12-10T09:30:00+01:00",
  updatedAt: "2026-12-11T10:00:00+01:00",
};
const detail = {
  ...summary,
  seoTitle: null,
  description: "d",
  body: "# Corps",
  figures: [],
  links: [],
};

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.spyOn(console, "error").mockImplementation(() => {});
});

const cases = [
  ["getCaseStudies", () => getCaseStudies(), [summary]],
  ["getCaseStudy", () => getCaseStudy("a"), detail],
] as const;

describe.each(cases)("%s", (_name, call, ok) => {
  it("returns the data, read without cache and with a timeout", async () => {
    const fetchMock = vi.fn<(req: Request) => Promise<Response>>(async () =>
      json(ok),
    );
    vi.stubGlobal("fetch", fetchMock);
    const timeout = vi.spyOn(AbortSignal, "timeout");
    await expect(call()).resolves.toEqual(ok);
    expect(timeout).toHaveBeenCalledWith(2000);
    expect(fetchMock.mock.calls[0]?.[0].cache).toBe("no-store");
  });

  it("returns null on a network error", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new TypeError("fetch failed");
      }),
    );
    await expect(call()).resolves.toBeNull();
  });

  it("returns null on a 500", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => new Response("x", { status: 500 })),
    );
    await expect(call()).resolves.toBeNull();
  });

  it("returns null on a malformed body", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ unexpected: true })),
    );
    await expect(call()).resolves.toBeNull();
  });
});

describe("getCaseStudy", () => {
  it("returns not_found on a 404", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ error: "not_found" }, 404)),
    );
    await expect(getCaseStudy("x")).resolves.toBe("not_found");
  });

  it("rejects a slug outside the pattern", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ ...detail, slug: "../x" })),
    );
    await expect(getCaseStudy("a")).resolves.toBeNull();
  });
});
