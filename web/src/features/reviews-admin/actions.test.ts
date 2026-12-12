import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { deleteReview, saveReview, setSelection } from "./actions";
import { REVIEW_ID as ID, reviewView } from "./fixtures";
import {
  INITIAL_DELETE_STATE,
  INITIAL_REVIEW_FORM_STATE,
  INITIAL_SELECTION_STATE,
} from "./messages";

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

let jar: { get: ReturnType<typeof vi.fn>; delete: ReturnType<typeof vi.fn> };
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: Route;
let role = "owner";

function apiCalls(): Request[] {
  return fetchMock.mock.calls
    .map(([request]) => request)
    .filter((request) => !request.url.endsWith("/api/admin/me"));
}

async function sentJson(index = 0): Promise<unknown> {
  const request = apiCalls()[index];
  if (!request) throw new Error("no API call");
  return request.clone().json();
}

function form(fields: Record<string, string>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

const filled = {
  id: ID,
  version: "3",
  text: "Une plateforme livrée dans les délais, avec une vraie rigueur.",
  author: "Claire Martin",
  authorRole: "CTO",
  source: "malt",
  sourceUrl: "https://www.malt.fr/profile/claire",
  rating: "5",
  receivedOn: "2026-11-02",
};

const expectedContent = {
  text: "Une plateforme livrée dans les délais, avec une vraie rigueur.",
  author: "Claire Martin",
  authorRole: "CTO",
  source: "malt",
  sourceUrl: "https://www.malt.fr/profile/claire",
  rating: 5,
  receivedOn: "2026-11-02",
};

beforeEach(() => {
  role = "owner";
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(200, reviewView({ version: 4 }));
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("saveReview", () => {
  it("puts the full content with the rendered version", async () => {
    const result = await saveReview(INITIAL_REVIEW_FORM_STATE, form(filled));

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe(`http://api.test:8080/api/admin/reviews/${ID}`);
    expect(await sentJson()).toEqual({ version: 3, changes: expectedContent });
    expect(result.message).toBe("Avis enregistré.");
    expect(result.review?.version).toBe(4);
    expect(result.review?.values.author).toBe("Claire Martin");
    expect(revalidatePath).toHaveBeenCalledWith(`/admin/avis/${ID}`);
  });

  it("sends empty optional fields as null", async () => {
    await saveReview(
      INITIAL_REVIEW_FORM_STATE,
      form({ ...filled, authorRole: "", rating: "", receivedOn: "" }),
    );

    expect(await sentJson()).toEqual({
      version: 3,
      changes: {
        ...expectedContent,
        authorRole: null,
        rating: null,
        receivedOn: null,
      },
    });
  });

  it("creates a review, then opens it", async () => {
    apiRoute = () => json(201, reviewView());

    await expect(
      saveReview(
        INITIAL_REVIEW_FORM_STATE,
        form({ ...filled, id: "", version: "" }),
      ),
    ).rejects.toThrow("NEXT_REDIRECT");

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe("http://api.test:8080/api/admin/reviews");
    expect(await sentJson()).toEqual(expectedContent);
    expect(redirect).toHaveBeenCalledWith(`/admin/avis/${ID}?cree=1`);
  });

  it("shows the API message under the link", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          {
            field: "sourceUrl",
            message: "Le lien doit mener à l'avis sur Malt.",
          },
        ],
      });

    const result = await saveReview(INITIAL_REVIEW_FORM_STATE, form(filled));

    expect(result.errors).toEqual({
      sourceUrl: "Le lien doit mener à l'avis sur Malt.",
    });
    expect(result.formError).toBe("Corrigez les champs signalés.");
  });

  it("sends a non-numeric rating as typed", async () => {
    apiRoute = () =>
      json(422, {
        violations: [{ field: "rating", message: "Valeur invalide." }],
      });

    const result = await saveReview(
      INITIAL_REVIEW_FORM_STATE,
      form({ ...filled, rating: "abc" }),
    );

    expect(await sentJson()).toMatchObject({ changes: { rating: "abc" } });
    expect(result.errors.rating).toBe("Valeur invalide.");
  });

  it("maps the 403 of an agent editing a displayed review", async () => {
    role = "agent";
    apiRoute = () => json(403, { error: "forbidden" });

    const result = await saveReview(INITIAL_REVIEW_FORM_STATE, form(filled));

    expect(result.formError).toBe("Action réservée au compte de Jean.");
    expect(result.errors).toEqual({});
  });

  it("asks to reload on a stale version", async () => {
    apiRoute = () => json(409, { error: "conflict" });

    const result = await saveReview(INITIAL_REVIEW_FORM_STATE, form(filled));

    expect(result.formError).toBe(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(result.conflict).toBe(true);
  });

  it("answers a generic error when the API is down", async () => {
    apiRoute = () => {
      throw new Error("down");
    };

    const result = await saveReview(INITIAL_REVIEW_FORM_STATE, form(filled));

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(1);
  });

  it("rejects a malformed id without calling the API", async () => {
    const result = await saveReview(
      INITIAL_REVIEW_FORM_STATE,
      form({ ...filled, id: "nope" }),
    );

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("setSelection", () => {
  it("selects and returns the new version", async () => {
    apiRoute = () => json(200, reviewView({ version: 4, selected: true }));

    const result = await setSelection(
      INITIAL_SELECTION_STATE,
      form({ id: ID, version: "3", intent: "select" }),
    );

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/reviews/${ID}/select`,
    );
    expect(await sentJson()).toEqual({ version: 3 });
    expect(result.message).toBe("Avis affiché sur le site.");
    expect(result.review).toEqual({ version: 4, selected: true });
    expect(revalidatePath).toHaveBeenCalledWith("/admin/avis");
  });

  it("unselects", async () => {
    apiRoute = () => json(200, reviewView({ version: 5, selected: false }));

    const result = await setSelection(
      INITIAL_SELECTION_STATE,
      form({ id: ID, version: "4", intent: "unselect" }),
    );

    expect(apiCalls()[0]?.url).toBe(
      `http://api.test:8080/api/admin/reviews/${ID}/unselect`,
    );
    expect(await sentJson()).toEqual({ version: 4 });
    expect(result.message).toBe("Avis retiré du site.");
    expect(result.review).toEqual({ version: 5, selected: false });
  });

  it("maps the 403 of an agent trying to select", async () => {
    role = "agent";
    apiRoute = () => json(403, { error: "forbidden" });

    const result = await setSelection(
      INITIAL_SELECTION_STATE,
      form({ id: ID, version: "3", intent: "select" }),
    );

    expect(result.formError).toBe("Action réservée au compte de Jean.");
    expect(result.review).toBeUndefined();
  });

  it("a stale version gets the conflict message and « Recharger »", async () => {
    apiRoute = () => json(409, { error: "conflict" });

    const result = await setSelection(
      INITIAL_SELECTION_STATE,
      form({ id: ID, version: "3", intent: "select" }),
    );

    expect(result.formError).toBe(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(result.conflict).toBe(true);
    expect(result.review).toBeUndefined();
  });

  it("ignores an unknown intent", async () => {
    const result = await setSelection(
      INITIAL_SELECTION_STATE,
      form({ id: ID, version: "3", intent: "delete" }),
    );

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("deleteReview", () => {
  it("deletes then returns to the list", async () => {
    apiRoute = () => json(204);

    await expect(
      deleteReview(INITIAL_DELETE_STATE, form({ id: ID })),
    ).rejects.toThrow("NEXT_REDIRECT");

    expect(apiCalls()[0]?.method).toBe("DELETE");
    expect(redirect).toHaveBeenCalledWith("/admin/avis?supprime=1");
  });

  it("maps the 403 of an agent", async () => {
    role = "agent";
    apiRoute = () => json(403, { error: "forbidden" });

    const result = await deleteReview(INITIAL_DELETE_STATE, form({ id: ID }));

    expect(result.formError).toBe("Action réservée au compte de Jean.");
    expect(redirect).not.toHaveBeenCalled();
  });

  it("reports a review that is already gone", async () => {
    apiRoute = () => json(404, { error: "not_found" });

    const result = await deleteReview(INITIAL_DELETE_STATE, form({ id: ID }));

    expect(result.formError).toBe("Cet avis n'existe plus.");
  });
});
