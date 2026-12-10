import { beforeEach, describe, expect, it, vi } from "vitest";
import { getArticle } from "./getArticle";
import { getArticles } from "./getArticles";
import { getCategories } from "./getCategories";

const summary = {
  slug: "a",
  title: "A",
  description: "d",
  category: { slug: "c", name: "C" },
  cover: null,
  publishedAt: "2026-12-10T09:30:00+01:00",
};
const page = { items: [summary], page: 1, pageSize: 10, total: 1 };
const article = { ...summary, seoTitle: null, body: "# Corps" };
const categories = [{ slug: "c", name: "C", articleCount: 1 }];

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.spyOn(console, "error").mockImplementation(() => {});
});

const cases = [
  ["getArticles", () => getArticles({ page: 1 }), page],
  ["getArticle", () => getArticle("a"), article],
  ["getCategories", () => getCategories(), categories],
] as const;

describe.each(cases)("%s", (_name, call, ok) => {
  it("returns the data on 200, with no-store and a timeout signal", async () => {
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

  it("returns null on a timeout", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => {
        throw new DOMException("timed out", "TimeoutError");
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

  it("returns null when API_INTERNAL_URL is unset", async () => {
    vi.stubEnv("API_INTERNAL_URL", "");
    vi.stubGlobal("fetch", vi.fn());
    await expect(call()).resolves.toBeNull();
  });
});

describe("getArticle", () => {
  it("returns the not_found marker on a 404", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ error: "not_found" }, 404)),
    );
    await expect(getArticle("nope")).resolves.toBe("not_found");
  });

  it("requests the slug in the path", async () => {
    const fetchMock = vi.fn<(req: Request) => Promise<Response>>(async () =>
      json(article),
    );
    vi.stubGlobal("fetch", fetchMock);
    await getArticle("mon-slug");
    expect(fetchMock.mock.calls[0]?.[0].url).toBe(
      "http://api.test:8080/api/articles/mon-slug",
    );
  });
});

describe("getArticles", () => {
  it("returns the not_found marker on a 404 (unknown category)", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ error: "not_found" }, 404)),
    );
    await expect(getArticles({ category: "x" })).resolves.toBe("not_found");
  });

  it("sends page and category as query parameters", async () => {
    const fetchMock = vi.fn<(req: Request) => Promise<Response>>(async () =>
      json(page),
    );
    vi.stubGlobal("fetch", fetchMock);
    await getArticles({ page: 3, category: "archi" });
    expect(fetchMock.mock.calls[0]?.[0].url).toBe(
      "http://api.test:8080/api/articles?page=3&category=archi",
    );
  });

  it("returns null on a 422", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json({ violations: [] }, 422)),
    );
    await expect(getArticles({ page: 1 })).resolves.toBeNull();
  });
});
