import { beforeEach, describe, expect, it, vi } from "vitest";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { saveSettings } from "./actions";

vi.mock("next/headers", () => ({ cookies: vi.fn(), headers: vi.fn() }));
vi.mock("next/navigation", () => ({
  redirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT ${url}`);
  }),
  unstable_rethrow: vi.fn((error: unknown) => {
    if (error instanceof Error && error.message.startsWith("NEXT_REDIRECT")) {
      throw error;
    }
  }),
}));

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

let jar: { get: ReturnType<typeof vi.fn>; delete: ReturnType<typeof vi.fn> };
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: (request: Request) => Response;
const INITIAL = { ok: false, formError: null };

function apiCalls(): Request[] {
  return fetchMock.mock.calls
    .map(([request]) => request)
    .filter((request) => !request.url.endsWith("/api/admin/me"));
}

function form(checked: boolean): FormData {
  const data = new FormData();
  if (checked) data.set("agentCanPublish", "on");
  return data;
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(200, { agentCanPublish: true });
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role: "owner" })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("saveSettings", () => {
  it.each([
    [true, true],
    [false, false],
  ])("puts agentCanPublish=%s from the checkbox", async (checked, sent) => {
    const result = await saveSettings(INITIAL, form(checked));

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe("http://api.test:8080/api/admin/settings");
    expect(await request?.clone().json()).toEqual({ agentCanPublish: sent });
    expect(result).toEqual({ ok: true, formError: null });
  });

  it("shows the owner-only message on 403", async () => {
    apiRoute = () => json(403, { error: "forbidden" });
    expect(await saveSettings(INITIAL, form(true))).toEqual({
      ok: false,
      formError: "Action réservée au compte de Jean.",
    });
  });

  it("returns the generic error when the API fails or is unreachable", async () => {
    apiRoute = () => json(500, { error: "x" });
    expect((await saveSettings(INITIAL, form(true))).formError).toBe(
      "Erreur serveur, réessayez.",
    );
    apiRoute = () => {
      throw new TypeError("fetch failed");
    };
    expect((await saveSettings(INITIAL, form(true))).formError).toBe(
      "Erreur serveur, réessayez.",
    );
  });

  it("requires a session: redirects to the login with the page path", async () => {
    jar.get.mockReturnValue(undefined);
    await expect(saveSettings(INITIAL, form(true))).rejects.toThrow(
      "NEXT_REDIRECT",
    );
    expect(redirect).toHaveBeenCalledWith(
      `/admin/login?next=${encodeURIComponent("/admin/reglages")}`,
    );
  });

  it("a 401 from the API clears the cookie and goes to the login", async () => {
    apiRoute = () => json(401, { error: "unauthorized" });
    await expect(saveSettings(INITIAL, form(true))).rejects.toThrow(
      "NEXT_REDIRECT",
    );
    expect(jar.delete).toHaveBeenCalled();
  });
});
