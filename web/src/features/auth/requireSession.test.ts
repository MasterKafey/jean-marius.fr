import { beforeEach, describe, expect, it, vi } from "vitest";
import { headers } from "next/headers";
import { redirect } from "next/navigation";
import { requireSession } from "./requireSession";
import { getSession, safeNext } from "./session";

vi.mock("next/headers", () => ({ headers: vi.fn(), cookies: vi.fn() }));
vi.mock("next/navigation", () => ({
  redirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT ${url}`);
  }),
}));
vi.mock("./session", async (importOriginal) => ({
  ...(await importOriginal<typeof import("./session")>()),
  getSession: vi.fn(),
}));

function stubHeaders(values: Record<string, string>) {
  vi.mocked(headers).mockResolvedValue(new Headers(values) as never);
}

function redirectedTo(): URL {
  const url = vi.mocked(redirect).mock.calls[0]?.[0];
  return new URL(String(url), "http://localhost");
}

beforeEach(() => {
  stubHeaders({});
});

describe("requireSession", () => {
  it("requireSession redirects with next when session is missing", async () => {
    vi.mocked(getSession).mockResolvedValue(null);

    await expect(
      requireSession("/admin/articles/abc?status=draft"),
    ).rejects.toThrow("NEXT_REDIRECT");

    const url = redirectedTo();
    expect(url.pathname).toBe("/admin/login");
    expect(url.searchParams.get("next")).toBe(
      "/admin/articles/abc?status=draft",
    );
    // Le chemin transmis survit a la validation du login.
    expect(safeNext(url.searchParams.get("next"))).toBe(
      "/admin/articles/abc?status=draft",
    );
  });

  it("falls back on the path set by the proxy when none is given", async () => {
    vi.mocked(getSession).mockResolvedValue(null);
    stubHeaders({ "x-admin-path": "/admin/articles" });

    await expect(requireSession()).rejects.toThrow("NEXT_REDIRECT");

    expect(redirectedTo().searchParams.get("next")).toBe("/admin/articles");
  });

  it("never puts an unsafe path in next", async () => {
    vi.mocked(getSession).mockResolvedValue(null);

    await expect(requireSession("//evil.com/admin/")).rejects.toThrow(
      "NEXT_REDIRECT",
    );

    expect(redirectedTo().toString()).toBe(
      "http://localhost/admin/login?next=%2Fadmin",
    );
  });

  it("redirects without next when no path is known", async () => {
    vi.mocked(getSession).mockResolvedValue(null);

    await expect(requireSession()).rejects.toThrow("NEXT_REDIRECT");

    expect(redirect).toHaveBeenCalledWith("/admin/login?next=%2Fadmin");
  });

  it("returns the session with its role", async () => {
    const session = { token: "t", role: "agent", email: "a@x.test" } as const;
    vi.mocked(getSession).mockResolvedValue(session);

    await expect(requireSession("/admin/articles")).resolves.toEqual(session);
    expect(redirect).not.toHaveBeenCalled();
  });
});
