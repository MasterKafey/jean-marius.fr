import { beforeEach, describe, expect, it, vi } from "vitest";
import { cookies } from "next/headers";
import { getSession, safeNext, sessionCookieOptions } from "./session";

vi.mock("next/headers", () => ({ cookies: vi.fn() }));

function stubCookies(token: string | undefined) {
  const jar = {
    get: vi.fn((name: string) =>
      token !== undefined && name === "jm_session"
        ? { name, value: token }
        : undefined,
    ),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  return jar;
}

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

describe("getSession", () => {
  beforeEach(() => {
    vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  });

  it("returns null without calling the API when there is no cookie", async () => {
    stubCookies(undefined);
    const fetchMock = vi.fn();
    vi.stubGlobal("fetch", fetchMock);

    await expect(getSession()).resolves.toBeNull();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("returns the token, role and e-mail on a 200", async () => {
    stubCookies("tok");
    vi.stubGlobal(
      "fetch",
      vi.fn(async () =>
        json(200, { id: "1", email: "jean@example.test", role: "owner" }),
      ),
    );

    await expect(getSession()).resolves.toEqual({
      token: "tok",
      role: "owner",
      email: "jean@example.test",
    });
  });

  it("returns null and deletes the cookie when /api/admin/me answers 401", async () => {
    const jar = stubCookies("expired");
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json(401, { error: "unauthorized" })),
    );

    await expect(getSession()).resolves.toBeNull();
    expect(jar.delete).toHaveBeenCalledWith({
      name: "jm_session",
      path: "/admin",
    });
  });

  it("still returns null when the cookie cannot be deleted while rendering", async () => {
    const jar = stubCookies("expired");
    jar.delete.mockImplementation(() => {
      throw new Error("Cookies can only be modified in a Server Action");
    });
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json(401, { error: "unauthorized" })),
    );

    await expect(getSession()).resolves.toBeNull();
  });

  it("throws on a 5xx instead of logging the user out", async () => {
    const jar = stubCookies("tok");
    vi.stubGlobal(
      "fetch",
      vi.fn(async () => json(500, { error: "x" })),
    );

    await expect(getSession()).rejects.toThrow();
    expect(jar.delete).not.toHaveBeenCalled();
  });
});

describe("safeNext", () => {
  it.each([
    ["/admin/disponibilite", "/admin/disponibilite"],
    ["/admin/disponibilite?a=1", "/admin/disponibilite?a=1"],
    ["/admin/a/b", "/admin/a/b"],
  ])("accepts %s", (input, expected) => {
    expect(safeNext(input)).toBe(expected);
  });

  it.each([
    "//evil.com",
    "//admin/x",
    "/admin/../x",
    "/admin/./x",
    "/admin/%2e%2e/x",
    "/\\evil",
    "/admin/\\evil",
    "https://evil.com/admin/",
    "http://evil.com",
    "javascript:alert(1)",
    "/admin/x\r\nSet-Cookie: a=b",
    "/admin@evil",
    "/admin@evil.com/",
    "/%2F%2Fevil",
    "/%2f%2fevil.com/admin/",
    "/admin",
    "/administrator",
    "/other",
    "",
  ])("rejects %j", (input) => {
    expect(safeNext(input)).toBe("/admin");
  });

  it("falls back for null, undefined and non-strings", () => {
    expect(safeNext(null)).toBe("/admin");
    expect(safeNext(undefined)).toBe("/admin");
  });
});

describe("sessionCookieOptions", () => {
  it("is httpOnly, secure, lax, scoped to /admin and expires with the token", () => {
    vi.stubEnv("NODE_ENV", "production");
    expect(sessionCookieOptions("2027-01-05T10:00:00+00:00")).toEqual({
      httpOnly: true,
      secure: true,
      sameSite: "lax",
      path: "/admin",
      expires: new Date("2027-01-05T10:00:00+00:00"),
    });
  });

  it("is not secure in development", () => {
    vi.stubEnv("NODE_ENV", "development");
    expect(sessionCookieOptions(null).secure).toBe(false);
  });

  it("is a session cookie when the token never expires", () => {
    expect(sessionCookieOptions(null)).not.toHaveProperty("expires");
  });
});
