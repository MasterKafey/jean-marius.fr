import { beforeEach, describe, expect, it, vi } from "vitest";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { login, logout } from "./actions";

vi.mock("next/headers", () => ({ cookies: vi.fn(), headers: vi.fn() }));
vi.mock("next/navigation", () => ({
  redirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT ${url}`);
  }),
}));

const prev = { error: null, email: "" };

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

function json(status: number, body: unknown, extra = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json", ...extra },
  });
}

let jar: {
  get: ReturnType<typeof vi.fn>;
  set: ReturnType<typeof vi.fn>;
  delete: ReturnType<typeof vi.fn>;
};
let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    set: vi.fn(),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  vi.mocked(headers).mockResolvedValue(
    new Headers({ "x-forwarded-for": "10.0.0.1, 203.0.113.7" }) as never,
  );
  fetchMock = vi.fn();
  vi.stubGlobal("fetch", fetchMock);
});

const credentials = { email: "jean@example.test", password: "secret-password" };

describe("login", () => {
  it("sets the session cookie and redirects to a safe next", async () => {
    fetchMock.mockResolvedValue(
      json(200, {
        token: "tok-123",
        expiresAt: "2027-01-05T10:00:00+00:00",
        role: "owner",
      }),
    );

    await expect(
      login(prev, form({ ...credentials, next: "/admin/disponibilite" })),
    ).rejects.toThrow("NEXT_REDIRECT /admin/disponibilite");
    expect(jar.set).toHaveBeenCalledWith(
      "jm_session",
      "tok-123",
      expect.objectContaining({
        httpOnly: true,
        sameSite: "lax",
        path: "/admin",
        expires: new Date("2027-01-05T10:00:00+00:00"),
      }),
    );
  });

  it("ignores an unsafe next", async () => {
    fetchMock.mockResolvedValue(
      json(200, { token: "t", expiresAt: null, role: "agent" }),
    );

    await expect(
      login(prev, form({ ...credentials, next: "//evil.com" })),
    ).rejects.toThrow("NEXT_REDIRECT /admin");
    expect(redirect).toHaveBeenCalledWith("/admin");
  });

  it("sends the visitor IP with the proxy secret", async () => {
    vi.stubEnv("CONTACT_PROXY_SECRET", "test-proxy-secret");
    fetchMock.mockResolvedValue(json(401, { error: "invalid_credentials" }));

    await login(prev, form(credentials));

    const request = fetchMock.mock.calls[0]?.[0] as Request;
    expect(request.url).toBe("http://api.test:8080/api/auth/login");
    expect(request.headers.get("X-Client-Ip")).toBe("203.0.113.7");
    expect(request.headers.get("X-Contact-Proxy-Key")).toBe(
      "test-proxy-secret",
    );
  });

  it("sends no forwarded IP without the proxy secret", async () => {
    vi.stubEnv("CONTACT_PROXY_SECRET", "");
    fetchMock.mockResolvedValue(json(401, { error: "invalid_credentials" }));

    await login(prev, form(credentials));

    const request = fetchMock.mock.calls[0]?.[0] as Request;
    expect(request.headers.get("X-Client-Ip")).toBeNull();
    expect(request.headers.get("X-Contact-Proxy-Key")).toBeNull();
  });

  it("shows 'Identifiants invalides.' on 401 and keeps the e-mail only", async () => {
    fetchMock.mockResolvedValue(json(401, { error: "invalid_credentials" }));

    const state = await login(prev, form(credentials));

    expect(state).toEqual({
      error: "Identifiants invalides.",
      email: "jean@example.test",
    });
    expect(JSON.stringify(state)).not.toContain("secret-password");
    expect(jar.set).not.toHaveBeenCalled();
  });

  it("shows the throttling message on 429", async () => {
    fetchMock.mockResolvedValue(
      json(429, { error: "too_many_attempts" }, { "Retry-After": "60" }),
    );

    await expect(login(prev, form(credentials))).resolves.toMatchObject({
      error: "Trop de tentatives. Réessayez dans quelques minutes.",
    });
  });

  it("shows a generic error on 400", async () => {
    fetchMock.mockResolvedValue(json(400, { error: "invalid_request" }));

    await expect(login(prev, form(credentials))).resolves.toMatchObject({
      error: "Erreur serveur, réessayez.",
    });
  });

  it("shows a generic error on a network failure", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    fetchMock.mockRejectedValue(new TypeError("fetch failed"));

    await expect(login(prev, form(credentials))).resolves.toMatchObject({
      error: "Erreur serveur, réessayez.",
    });
    expect(error).toHaveBeenCalledTimes(1);
  });
});

describe("logout", () => {
  it("calls the API, deletes the cookie and redirects", async () => {
    fetchMock.mockResolvedValue(new Response(null, { status: 204 }));

    await expect(logout()).rejects.toThrow("NEXT_REDIRECT /admin/login");
    const request = fetchMock.mock.calls[0]?.[0] as Request;
    expect(request.url).toBe("http://api.test:8080/api/auth/logout");
    expect(request.headers.get("Authorization")).toBe("Bearer tok");
    expect(jar.delete).toHaveBeenCalledWith({
      name: "jm_session",
      path: "/admin",
    });
  });

  it("still deletes the cookie when the API call fails", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    fetchMock.mockRejectedValue(new TypeError("fetch failed"));

    await expect(logout()).rejects.toThrow("NEXT_REDIRECT /admin/login");
    expect(jar.delete).toHaveBeenCalledWith({
      name: "jm_session",
      path: "/admin",
    });
    expect(error).toHaveBeenCalledTimes(1);
  });
});
