import { beforeEach, describe, expect, it, vi } from "vitest";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { saveAvailability } from "./actions";

vi.mock("next/headers", () => ({ cookies: vi.fn() }));
vi.mock("next/navigation", () => ({
  redirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT ${url}`);
  }),
  // Comme le vrai : ne relance que les erreurs internes de Next (redirection).
  unstable_rethrow: vi.fn((error: unknown) => {
    if (error instanceof Error && error.message.startsWith("NEXT_REDIRECT")) {
      throw error;
    }
  }),
}));
// La session suit le cookie du test, sans appel a /api/admin/me : `fetchMock`
// ne voit que l'appel de l'action. `requireSession` reste le vrai.
vi.mock("@/features/auth/session", async (importOriginal) => {
  const original =
    await importOriginal<typeof import("@/features/auth/session")>();
  return {
    ...original,
    getSession: vi.fn(async () => {
      const token = (await cookies()).get("jm_session")?.value;
      return token
        ? { token, role: "owner", email: "jean@example.test" }
        : null;
    }),
  };
});

const LOGIN_WITH_NEXT = `/admin/login?next=${encodeURIComponent("/admin/disponibilite")}`;

const prev = { ok: false, errors: {} };

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

let jar: { get: ReturnType<typeof vi.fn>; delete: ReturnType<typeof vi.fn> };
let fetchMock: ReturnType<typeof vi.fn>;

function sentBody(): unknown {
  const request = fetchMock.mock.calls[0]?.[0] as Request;
  return request.clone().json();
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  fetchMock = vi.fn(async () =>
    json(200, {
      status: "on_mission",
      effectiveStatus: "on_mission",
      availableFrom: null,
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    }),
  );
  vi.stubGlobal("fetch", fetchMock);
});

describe("saveAvailability", () => {
  it("sends availableFrom null and message null for a status without date", async () => {
    const result = await saveAvailability(
      prev,
      form({
        status: "on_mission",
        availableFrom: "2027-01-05",
        message: "  ",
      }),
    );

    expect(result).toEqual({ ok: true, errors: {} });
    expect(await sentBody()).toEqual({
      status: "on_mission",
      availableFrom: null,
      message: null,
    });
  });

  it("sends the date for available_from and the message untrimmed", async () => {
    await saveAvailability(
      prev,
      form({
        status: "available_from",
        availableFrom: "2027-01-05",
        message: " Bonjour ",
      }),
    );

    expect(await sentBody()).toEqual({
      status: "available_from",
      availableFrom: "2027-01-05",
      message: " Bonjour ",
    });
  });

  it("sends null, never an empty string, when the date is empty", async () => {
    await saveAvailability(
      prev,
      form({ status: "available_from", availableFrom: "", message: "" }),
    );

    expect(await sentBody()).toEqual({
      status: "available_from",
      availableFrom: null,
      message: null,
    });
  });

  it("maps 422 violations to errors by field, verbatim, without revalidating", async () => {
    fetchMock.mockResolvedValue(
      json(422, {
        violations: [
          {
            field: "availableFrom",
            message: "Indiquez la date de disponibilité.",
          },
          { field: "message", message: "140 caractères maximum." },
        ],
      }),
    );

    const result = await saveAvailability(
      prev,
      form({ status: "available_from", availableFrom: "", message: "x" }),
    );

    expect(result).toEqual({
      ok: false,
      errors: {
        availableFrom: "Indiquez la date de disponibilité.",
        message: "140 caractères maximum.",
      },
    });
  });

  it("deletes the cookie and redirects to the login on 401", async () => {
    fetchMock.mockResolvedValue(json(401, { error: "unauthorized" }));

    await expect(
      saveAvailability(prev, form({ status: "available" })),
    ).rejects.toThrow("NEXT_REDIRECT /admin/login");
    expect(jar.delete).toHaveBeenCalledWith({
      name: "jm_session",
      path: "/admin",
    });
    expect(redirect).toHaveBeenCalledWith(LOGIN_WITH_NEXT);
  });

  it("keeps the form and returns the generic error when the session check fails", async () => {
    const { getSession } = await import("@/features/auth/session");
    vi.mocked(getSession).mockRejectedValueOnce(
      new Error("Session check failed (500)."),
    );
    vi.spyOn(console, "error").mockImplementation(() => {});

    const result = await saveAvailability(prev, form({ status: "available" }));

    expect(result).toEqual({
      ok: false,
      errors: {},
      formError: "Erreur serveur, réessayez.",
    });
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("redirects to the login when there is no session (requireSession)", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(
      saveAvailability(prev, form({ status: "available" })),
    ).rejects.toThrow("NEXT_REDIRECT /admin/login");
    expect(redirect).toHaveBeenCalledWith(LOGIN_WITH_NEXT);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("returns a generic form error on 5xx", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    fetchMock.mockResolvedValue(json(500, { error: "x" }));

    await expect(
      saveAvailability(prev, form({ status: "available" })),
    ).resolves.toEqual({
      ok: false,
      errors: {},
      formError: "Erreur serveur, réessayez.",
    });
    expect(error).toHaveBeenCalledTimes(1);
  });

  it("returns a generic form error on a network failure, without leaking the token", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    fetchMock.mockRejectedValue(new TypeError("fetch failed"));

    await expect(
      saveAvailability(prev, form({ status: "available" })),
    ).resolves.toMatchObject({
      ok: false,
      formError: "Erreur serveur, réessayez.",
    });
    expect(JSON.stringify(error.mock.calls)).not.toContain("tok");
  });

  it("ignores violations on fields the form does not have", async () => {
    fetchMock.mockResolvedValue(
      json(422, {
        violations: [
          { field: "title", message: "Le titre est obligatoire." },
          { field: "message", message: "140 caractères maximum." },
        ],
      }),
    );

    await expect(
      saveAvailability(prev, form({ status: "on_mission", message: "x" })),
    ).resolves.toEqual({
      ok: false,
      errors: { message: "140 caractères maximum." },
    });
  });

  it("lets the API reject an unknown status", async () => {
    fetchMock.mockResolvedValue(
      json(422, {
        violations: [{ field: "status", message: "Statut inconnu." }],
      }),
    );

    await expect(
      saveAvailability(prev, form({ status: "nope" })),
    ).resolves.toEqual({
      ok: false,
      errors: { status: "Statut inconnu." },
    });
  });
});
