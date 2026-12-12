import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { changeMessageStatus, deleteMessage } from "./actions";
import { MESSAGE_ID as ID, messageView } from "./fixtures";
import { INITIAL_STATE } from "./labels";

vi.mock("next/headers", () => ({ cookies: vi.fn(), headers: vi.fn() }));
vi.mock("next/cache", () => ({ revalidatePath: vi.fn() }));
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

type Route = (request: Request) => Response | Promise<Response>;

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: Route;

function apiCalls(): Request[] {
  return fetchMock.mock.calls
    .map(([request]) => request)
    .filter((request) => !request.url.endsWith("/api/admin/me"));
}

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.mocked(cookies).mockResolvedValue({
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  } as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(200, messageView({ status: "lu" }));
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role: "owner" })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
  vi.mocked(revalidatePath).mockClear();
});

describe("changeMessageStatus", () => {
  it("posts the status and returns the one the API gives back", async () => {
    const result = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "lu" }),
    );

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/contact-messages/${ID}/status`,
    );
    expect(await request?.clone().json()).toEqual({ status: "lu" });
    expect(result.status).toBe("lu");
    expect(result.formError).toBeNull();
    expect(revalidatePath).toHaveBeenCalledWith("/admin", "layout");
  });

  it("accepts indesirable, and non_lu coming back from it", async () => {
    apiRoute = () => json(200, messageView({ status: "indesirable" }));
    const spam = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "indesirable" }),
    );
    expect(await apiCalls()[0]?.clone().json()).toEqual({
      status: "indesirable",
    });
    expect(spam.status).toBe("indesirable");
    expect(spam.message).toBe("Statut mis à jour : Indésirable.");
  });

  it("rejects an unknown status without calling the API", async () => {
    const result = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "spam" }),
    );
    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });

  it("maps 403 to the owner-only message", async () => {
    apiRoute = () => json(403, { error: "forbidden" });
    const result = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "lu" }),
    );
    expect(result.formError).toBe("Action réservée au compte de Jean.");
    expect(result.status).toBeUndefined();
  });

  it("says the message is gone on 404", async () => {
    apiRoute = () => json(404, { error: "not_found" });
    const result = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "lu" }),
    );
    expect(result.formError).toBe("Ce message n'existe plus.");
  });

  it("answers with a generic error when the API is down", async () => {
    apiRoute = () => {
      throw new Error("down");
    };
    const result = await changeMessageStatus(
      INITIAL_STATE,
      form({ id: ID, status: "lu" }),
    );
    expect(result.formError).toBe("Erreur serveur, réessayez.");
  });
});

describe("deleteMessage", () => {
  it("deletes, revalidates and redirects to the list", async () => {
    apiRoute = () => json(204);
    await expect(
      deleteMessage(INITIAL_STATE, form({ id: ID })),
    ).rejects.toThrow("NEXT_REDIRECT /admin/messages?supprime=1");
    expect(apiCalls()[0]?.method).toBe("DELETE");
    expect(revalidatePath).toHaveBeenCalledWith("/admin", "layout");
  });

  it("maps 403 and 404 without redirecting", async () => {
    apiRoute = () => json(403, { error: "forbidden" });
    expect(
      (await deleteMessage(INITIAL_STATE, form({ id: ID }))).formError,
    ).toBe("Action réservée au compte de Jean.");
    apiRoute = () => json(404, { error: "not_found" });
    expect(
      (await deleteMessage(INITIAL_STATE, form({ id: ID }))).formError,
    ).toBe("Ce message n'existe plus.");
  });

  it("refuses a malformed id without calling the API", async () => {
    const result = await deleteMessage(INITIAL_STATE, form({ id: "../x" }));
    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});
