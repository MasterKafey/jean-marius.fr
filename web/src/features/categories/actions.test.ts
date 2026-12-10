import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { createCategory, deleteCategory, renameCategory } from "./actions";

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

const ID = "0190a0b4-2f1e-7c3a-9b1d-000000000001";

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

function violations(...list: { field: string; message: string }[]) {
  return json(422, { violations: list });
}

const category = {
  id: ID,
  name: "Missions",
  slug: "missions",
  articleCount: 0,
};

let jar: { get: ReturnType<typeof vi.fn>; delete: ReturnType<typeof vi.fn> };
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: (request: Request) => Response;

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
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(201, category);
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role: "owner" })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("createCategory", () => {
  it("posts the name and confirms « Catégorie créée. »", async () => {
    const result = await createCategory(form({ name: "Missions" }));

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe("http://api.test:8080/api/admin/categories");
    expect(await request?.clone().json()).toEqual({ name: "Missions" });
    expect(result).toEqual({
      ok: true,
      message: "Catégorie créée.",
      fieldError: null,
      formError: null,
    });
    expect(revalidatePath).toHaveBeenCalledWith("/admin/categories");
  });

  it.each([
    "Le nom est obligatoire.",
    "60 caractères maximum.",
    "Cette catégorie existe déjà.",
    "Le nom doit contenir au moins une lettre ou un chiffre.",
  ])("maps « %s » under the Nom field", async (message) => {
    apiRoute = () => violations({ field: "name", message });

    const result = await createCategory(form({ name: "x" }));

    expect(result).toEqual({
      ok: false,
      message: null,
      fieldError: message,
      formError: null,
    });
    expect(revalidatePath).not.toHaveBeenCalled();
  });

  it("requires a session: redirects to the login with the page path", async () => {
    jar.get.mockReturnValue(undefined);
    await expect(createCategory(form({ name: "x" }))).rejects.toThrow(
      "NEXT_REDIRECT",
    );
    expect(redirect).toHaveBeenCalledWith(
      `/admin/login?next=${encodeURIComponent("/admin/categories")}`,
    );
    expect(apiCalls()).toHaveLength(0);
  });

  it("a 401 from the API clears the cookie and goes to the login", async () => {
    apiRoute = () => json(401, { error: "unauthorized" });
    await expect(createCategory(form({ name: "x" }))).rejects.toThrow(
      "NEXT_REDIRECT",
    );
    expect(jar.delete).toHaveBeenCalled();
  });

  it("returns the generic error when the API is unreachable or fails", async () => {
    apiRoute = () => {
      throw new TypeError("fetch failed");
    };
    expect((await createCategory(form({ name: "x" }))).formError).toBe(
      "Erreur serveur, réessayez.",
    );
    apiRoute = () => json(500, { error: "x" });
    expect((await createCategory(form({ name: "x" }))).formError).toBe(
      "Erreur serveur, réessayez.",
    );
  });
});

describe("renameCategory", () => {
  it("puts the new name and confirms « Catégorie renommée. »", async () => {
    apiRoute = () => json(200, { ...category, name: "Mission" });

    const result = await renameCategory(form({ id: ID, name: "Mission" }));

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/categories/${ID}`,
    );
    expect(await request?.clone().json()).toEqual({ name: "Mission" });
    expect(result.message).toBe("Catégorie renommée.");
    expect(revalidatePath).toHaveBeenCalledWith("/admin/categories");
  });

  it("shows the owner-only message on 403 and « Cette catégorie n'existe plus. » on 404", async () => {
    apiRoute = () => json(403, { error: "forbidden" });
    expect((await renameCategory(form({ id: ID, name: "x" }))).formError).toBe(
      "Action réservée au compte de Jean.",
    );
    apiRoute = () => json(404, { error: "not_found" });
    expect((await renameCategory(form({ id: ID, name: "x" }))).formError).toBe(
      "Cette catégorie n'existe plus.",
    );
  });

  it("refuses a malformed id without calling the API", async () => {
    const result = await renameCategory(form({ id: "../x", name: "x" }));
    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("deleteCategory", () => {
  it("deletes and confirms « Catégorie supprimée. »", async () => {
    apiRoute = () => new Response(null, { status: 204 });

    const result = await deleteCategory(form({ id: ID }));

    expect(apiCalls()[0]?.method).toBe("DELETE");
    expect(result.message).toBe("Catégorie supprimée.");
    expect(revalidatePath).toHaveBeenCalledWith("/admin/categories");
  });

  it("delete category shows API message", async () => {
    apiRoute = () =>
      violations({
        field: "category",
        message: "Cette catégorie contient des articles.",
      });

    const result = await deleteCategory(form({ id: ID }));

    expect(result).toEqual({
      ok: false,
      message: null,
      fieldError: null,
      formError: "Cette catégorie contient des articles.",
    });
  });
});
