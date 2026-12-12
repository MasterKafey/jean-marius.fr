import { renderToStaticMarkup } from "react-dom/server";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import {
  renderPreview,
  runLifecycle,
  saveArticle,
  uploadCover,
} from "./actions";
import {
  CONFLICT_MESSAGE,
  FORBIDDEN_MESSAGE,
  INITIAL_FORM_STATE,
  INITIAL_LIFECYCLE_STATE,
} from "./messages";

vi.mock("next/headers", () => ({ cookies: vi.fn(), headers: vi.fn() }));
vi.mock("next/cache", () => ({ revalidatePath: vi.fn() }));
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

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";
const CATEGORY = "0190a0b4-2f1e-7c3a-9b1d-000000000001";
const MEDIA = "0190a0b4-2f1e-7c3a-9b1d-000000000002";

type Route = (request: Request) => Response | Promise<Response>;

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

const me = { id: "1", email: "jean@example.test", role: "owner" };

function article(overrides: Record<string, unknown> = {}) {
  return {
    id: ID,
    status: "draft",
    scheduled: false,
    version: 4,
    content: {
      title: "Titre",
      seoTitle: null,
      slug: "titre",
      description: "",
      body: "",
      categoryId: null,
      coverMediaId: null,
      coverAlt: null,
      coverUrl: null,
    },
    pendingRevision: null,
    publishedAt: null,
    formerSlugs: [],
    createdAt: "2026-12-10T09:00:00+01:00",
    updatedAt: "2026-12-10T09:00:00+01:00",
    ...overrides,
  };
}

let jar: { get: ReturnType<typeof vi.fn>; delete: ReturnType<typeof vi.fn> };
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: Route;

/** Requetes vers l'API hors `/api/admin/me` (la verification de session). */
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

function form(fields: Record<string, string | Blob>): FormData {
  const data = new FormData();
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  return data;
}

const filled = {
  id: ID,
  version: "4",
  title: "Industrialiser le code assisté",
  seoTitle: "",
  slug: "industrialiser",
  description: "Une description.",
  categoryId: CATEGORY,
  coverMediaId: MEDIA,
  coverAlt: "Un schéma",
  body: "# Bonjour",
};

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  jar = {
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  };
  vi.mocked(cookies).mockResolvedValue(jar as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(200, { outcome: "applied", article: article() });
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me") ? json(200, me) : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("saveArticle", () => {
  it("requires a session: redirects to the login with the article path", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(saveArticle(INITIAL_FORM_STATE, form(filled))).rejects.toThrow(
      "NEXT_REDIRECT",
    );

    expect(redirect).toHaveBeenCalledWith(
      `/admin/login?next=${encodeURIComponent(`/admin/articles/${ID}`)}`,
    );
    expect(apiCalls()).toHaveLength(0);
  });

  it("sends the rendered version and every field, nulls for empty optional fields", async () => {
    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe(`http://api.test:8080/api/admin/articles/${ID}`);
    expect(await sentJson()).toEqual({
      version: 4,
      asRevision: false,
      changes: {
        title: "Industrialiser le code assisté",
        seoTitle: null,
        slug: "industrialiser",
        description: "Une description.",
        categoryId: CATEGORY,
        coverMediaId: MEDIA,
        coverAlt: "Un schéma",
        body: "# Bonjour",
      },
    });
    expect(result.message).toBe("Article enregistré.");
    expect(revalidatePath).toHaveBeenCalledWith(`/admin/articles/${ID}`);
  });

  it("returns the saved article so the form restarts from that snapshot", async () => {
    apiRoute = () =>
      json(200, {
        outcome: "applied",
        article: article({
          version: 5,
          content: { ...article().content, title: "Relu" },
        }),
      });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.article?.version).toBe(5);
    expect(result.article?.status).toBe("draft");
    expect(result.article?.values.title).toBe("Relu");
  });

  it("gives the agent the pending revision as the new snapshot", async () => {
    fetchMock.mockImplementation(async (request: Request) =>
      request.url.endsWith("/api/admin/me")
        ? json(200, { ...me, role: "agent" })
        : json(200, {
            outcome: "revision_saved",
            article: article({
              status: "published",
              version: 6,
              pendingRevision: {
                content: { ...article().content, title: "Proposé" },
                authorRole: "agent",
                createdAt: "2026-12-10T09:00:00+01:00",
                changedFields: ["title"],
              },
            }),
          }),
    );

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.article?.values.title).toBe("Proposé");
  });

  it("returns the generic error, not an exception, when the session check fails", async () => {
    fetchMock.mockImplementation(async (request: Request) =>
      request.url.endsWith("/api/admin/me")
        ? json(500, { error: "x" })
        : apiRoute(request),
    );

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
    expect(redirect).not.toHaveBeenCalled();
  });

  it("sums up a 422 with field errors only in the alert", async () => {
    apiRoute = () =>
      json(422, {
        violations: [{ field: "title", message: "Le titre est obligatoire." }],
      });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.errors).toEqual({ title: "Le titre est obligatoire." });
    expect(result.formError).toBe("Corrigez les champs signalés.");
  });

  it("sends asRevision when Jean ticks the box", async () => {
    await saveArticle(
      INITIAL_FORM_STATE,
      form({ ...filled, asRevision: "on" }),
    );

    expect(await sentJson()).toMatchObject({ asRevision: true });
  });

  it("revision_saved outcome shows the revision message", async () => {
    apiRoute = () =>
      json(200, { outcome: "revision_saved", article: article() });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.message).toBe(
      "Modification enregistrée comme révision : Jean doit la valider.",
    );
  });

  it("unchanged outcome says nothing was modified", async () => {
    apiRoute = () => json(200, { outcome: "unchanged", article: article() });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.message).toBe("Aucune modification.");
  });

  it("maps a 422 to the form fields, and unknown fields to the form alert", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          { field: "title", message: "120 caractères maximum." },
          { field: "slug", message: "Ce slug est déjà utilisé." },
          { field: "version", message: "Valeur invalide." },
        ],
      });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.errors).toEqual({
      title: "120 caractères maximum.",
      slug: "Ce slug est déjà utilisé.",
    });
    expect(result.formError).toBe("Valeur invalide.");
    expect(result.message).toBeNull();
    expect(revalidatePath).not.toHaveBeenCalled();
  });

  it("409 sets the conflict flag and never retries", async () => {
    apiRoute = () => json(409, { error: "conflict" });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.conflict).toBe(true);
    expect(result.formError).toBe(CONFLICT_MESSAGE);
    expect(apiCalls()).toHaveLength(1);
  });

  it("409 revision_pending explains that a revision is already waiting", async () => {
    apiRoute = () =>
      json(409, {
        error: "revision_pending",
        message:
          "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord.",
      });

    const result = await saveArticle(
      INITIAL_FORM_STATE,
      form({ ...filled, asRevision: "on" }),
    );

    expect(result.formError).toBe(
      "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord.",
    );
    expect(result.conflict).toBe(true);
    expect(apiCalls()).toHaveLength(1);
  });

  it("403 shows the owner-only message", async () => {
    apiRoute = () => json(403, { error: "forbidden" });

    const result = await saveArticle(INITIAL_FORM_STATE, form(filled));

    expect(result.formError).toBe(FORBIDDEN_MESSAGE);
  });

  it("creates a draft without an empty slug, then opens it", async () => {
    apiRoute = () => json(201, article());

    await expect(
      saveArticle(
        INITIAL_FORM_STATE,
        form({ ...filled, id: "", version: "", slug: "" }),
      ),
    ).rejects.toThrow("NEXT_REDIRECT");

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe("http://api.test:8080/api/admin/articles");
    const body = (await sentJson()) as Record<string, unknown>;
    expect(body).not.toHaveProperty("slug");
    expect(body).not.toHaveProperty("version");
    expect(redirect).toHaveBeenCalledWith(`/admin/articles/${ID}?cree=1`);
  });

  it("refuses an id that is not a UUID without calling the API", async () => {
    const result = await saveArticle(
      INITIAL_FORM_STATE,
      form({ ...filled, id: "../../settings" }),
    );

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });

  it("a 401 from the API clears the cookie and goes back to the login", async () => {
    apiRoute = () => json(401, { error: "unauthorized" });

    await expect(saveArticle(INITIAL_FORM_STATE, form(filled))).rejects.toThrow(
      "NEXT_REDIRECT",
    );

    expect(jar.delete).toHaveBeenCalled();
    expect(redirect).toHaveBeenCalledWith(
      `/admin/login?next=${encodeURIComponent(`/admin/articles/${ID}`)}`,
    );
  });
});

describe("runLifecycle", () => {
  it.each([
    ["submit", "submit-for-review"],
    ["back_to_draft", "back-to-draft"],
    ["unpublish", "unpublish"],
  ])("%s posts the rendered version to %s", async (intent, path) => {
    apiRoute = () => json(200, article());

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent }),
    );

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/articles/${ID}/${path}`,
    );
    expect(await sentJson()).toEqual({ version: 7 });
    expect(result.message).not.toBeNull();
    expect(revalidatePath).toHaveBeenCalledWith(`/admin/articles/${ID}`);
  });

  it.each([
    ["approve", "revision/approve", "validee"],
    ["reject", "revision/reject", "rejetee"],
  ])(
    "%s posts the rendered version to %s, then opens the article with a one-time flash",
    async (intent, path, flag) => {
      apiRoute = () => json(200, article({ status: "published" }));

      await expect(
        runLifecycle(
          INITIAL_LIFECYCLE_STATE,
          form({ id: ID, version: "7", intent }),
        ),
      ).rejects.toThrow("NEXT_REDIRECT");

      const request = apiCalls()[0];
      expect(request?.method).toBe("POST");
      expect(request?.url).toBe(
        `http://api.test:8080/api/admin/articles/${ID}/${path}`,
      );
      expect(await sentJson()).toEqual({ version: 7 });
      expect(revalidatePath).toHaveBeenCalledWith(`/admin/articles/${ID}`);
      expect(redirect).toHaveBeenCalledWith(
        `/admin/articles/${ID}?revision=${flag}`,
      );
    },
  );

  it("409 on approve keeps the revision page with the reload message", async () => {
    apiRoute = () => json(409, { error: "conflict" });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "approve" }),
    );

    expect(result.formError).toBe(CONFLICT_MESSAGE);
    expect(result.conflict).toBe(true);
    expect(redirect).not.toHaveBeenCalled();
    expect(apiCalls()).toHaveLength(1);
  });

  it("publishes at the Paris date of the field", async () => {
    apiRoute = () => json(200, article({ status: "published" }));

    await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({
        id: ID,
        version: "7",
        intent: "publish",
        publishedAt: "2027-07-14T09:00",
      }),
    );

    expect(await sentJson()).toEqual({
      version: 7,
      publishedAt: "2027-07-14T09:00:00+02:00",
    });
  });

  it("publishes now when the date is empty", async () => {
    apiRoute = () => json(200, article({ status: "published" }));

    await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "publish", publishedAt: "" }),
    );

    expect(await sentJson()).toEqual({ version: 7, publishedAt: null });
  });

  it("refuses a nonexistent Paris time with « Date invalide. »", async () => {
    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({
        id: ID,
        version: "7",
        intent: "publish",
        publishedAt: "2027-03-28T02:30",
      }),
    );

    expect(result.errors.publishedAt).toBe("Date invalide.");
    expect(apiCalls()).toHaveLength(0);
  });

  it("deletes with the version, then returns to the list", async () => {
    apiRoute = () => new Response(null, { status: 204 });

    await expect(
      runLifecycle(
        INITIAL_LIFECYCLE_STATE,
        form({ id: ID, version: "7", intent: "delete" }),
      ),
    ).rejects.toThrow("NEXT_REDIRECT");

    expect(apiCalls()[0]?.method).toBe("DELETE");
    expect(await sentJson()).toEqual({ version: 7 });
    expect(redirect).toHaveBeenCalledWith("/admin/articles?supprime=1");
  });

  it("409 shows the reload message", async () => {
    apiRoute = () => json(409, { error: "conflict" });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "submit" }),
    );

    expect(result.conflict).toBe(true);
    expect(result.formError).toBe(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(apiCalls()).toHaveLength(1);
  });

  it("403 shows the owner-only message", async () => {
    apiRoute = () => json(403, { error: "forbidden" });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "publish", publishedAt: "" }),
    );

    expect(result.formError).toBe("Action réservée au compte de Jean.");
  });

  it("puts content violations from publishing in the alert, the date under its field", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          {
            field: "description",
            message: "La description est obligatoire pour publier.",
          },
          { field: "publishedAt", message: "Date invalide." },
        ],
      });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "publish", publishedAt: "" }),
    );

    expect(result.errors).toEqual({ publishedAt: "Date invalide." });
    expect(result.formError).toBe(
      "La description est obligatoire pour publier.",
    );
  });

  it("requires a session", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(
      runLifecycle(
        INITIAL_LIFECYCLE_STATE,
        form({ id: ID, version: "7", intent: "delete" }),
      ),
    ).rejects.toThrow("NEXT_REDIRECT");
    expect(apiCalls()).toHaveLength(0);
  });

  it("refuses an unknown intent", async () => {
    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ id: ID, version: "7", intent: "explode" }),
    );

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("runLifecycle on a case study", () => {
  const study = (fields: Record<string, string>) =>
    form({ resource: "case-studies", id: ID, version: "7", ...fields });

  it.each([
    ["submit", "submit-for-review", "Étude de cas envoyée en relecture."],
    ["back_to_draft", "back-to-draft", "Étude de cas renvoyée en brouillon."],
    ["unpublish", "unpublish", "Étude de cas dépubliée."],
  ])("%s posts to the case study route %s", async (intent, path, message) => {
    apiRoute = () => json(200, article());

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      study({ intent }),
    );

    const request = apiCalls()[0];
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/case-studies/${ID}/${path}`,
    );
    expect(await sentJson()).toEqual({ version: 7 });
    expect(result.message).toBe(message);
    expect(revalidatePath).toHaveBeenCalledWith(`/admin/realisations/${ID}`);
  });

  it("publishes or schedules the case study", async () => {
    apiRoute = () => json(200, { ...article(), scheduled: true });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      study({ intent: "publish", publishedAt: "2027-07-14T09:00" }),
    );

    expect(apiCalls()[0]?.url).toBe(
      `http://api.test:8080/api/admin/case-studies/${ID}/publish`,
    );
    expect(await sentJson()).toEqual({
      version: 7,
      publishedAt: "2027-07-14T09:00:00+02:00",
    });
    expect(result.message).toBe("Étude de cas programmée.");
  });

  it.each([
    ["approve", "revision/approve", "validee"],
    ["reject", "revision/reject", "rejetee"],
  ])(
    "%s goes back to the case study with a flash",
    async (intent, path, flag) => {
      apiRoute = () => json(200, article({ status: "published" }));

      await expect(
        runLifecycle(INITIAL_LIFECYCLE_STATE, study({ intent })),
      ).rejects.toThrow("NEXT_REDIRECT");

      expect(apiCalls()[0]?.url).toBe(
        `http://api.test:8080/api/admin/case-studies/${ID}/${path}`,
      );
      expect(redirect).toHaveBeenCalledWith(
        `/admin/realisations/${ID}?revision=${flag}`,
      );
    },
  );

  it("deletes, then returns to the case study list", async () => {
    apiRoute = () => new Response(null, { status: 204 });

    await expect(
      runLifecycle(INITIAL_LIFECYCLE_STATE, study({ intent: "delete" })),
    ).rejects.toThrow("NEXT_REDIRECT");

    expect(apiCalls()[0]?.method).toBe("DELETE");
    expect(apiCalls()[0]?.url).toBe(
      `http://api.test:8080/api/admin/case-studies/${ID}`,
    );
    expect(redirect).toHaveBeenCalledWith("/admin/realisations?supprime=1");
  });

  it("shows « utilisée sur une page » when the deletion is refused", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          {
            field: "id",
            message: "Cette étude de cas est utilisée sur une page.",
          },
        ],
      });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      study({ intent: "delete" }),
    );

    expect(result.formError).toBe(
      "Cette étude de cas est utilisée sur une page.",
    );
    expect(redirect).not.toHaveBeenCalled();
  });

  it("404 says the case study no longer exists", async () => {
    apiRoute = () => json(404, { error: "not_found" });

    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      study({ intent: "submit" }),
    );

    expect(result.formError).toBe("Cette étude de cas n'existe plus.");
  });

  it("refuses an unknown resource", async () => {
    const result = await runLifecycle(
      INITIAL_LIFECYCLE_STATE,
      form({ resource: "pages", id: ID, version: "7", intent: "submit" }),
    );

    expect(result.formError).toBe("Erreur serveur, réessayez.");
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("uploadCover", () => {
  const png = new File([new Uint8Array([137, 80, 78, 71])], "c.png", {
    type: "image/png",
  });

  it("uploads the file and returns the media", async () => {
    apiRoute = () =>
      json(201, { id: MEDIA, url: "/media/abc.png", width: 10, height: 10 });

    const result = await uploadCover(form({ file: png }));

    expect(result).toEqual({ media: { id: MEDIA, url: "/media/abc.png" } });
    const request = apiCalls()[0];
    expect(request?.url).toBe("http://api.test:8080/api/admin/media");
    expect(request?.headers.get("content-type")).toContain(
      "multipart/form-data",
    );
  });

  it("maps the API refusal to the field", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          { field: "file", message: "Format accepté : JPEG, PNG ou WebP." },
        ],
      });

    const result = await uploadCover(form({ file: png }));

    expect(result).toEqual({ error: "Format accepté : JPEG, PNG ou WebP." });
  });

  it("refuses more than 5 Mo before calling the API", async () => {
    const big = new File([new Uint8Array(5 * 1024 * 1024 + 1)], "big.png");

    const result = await uploadCover(form({ file: big }));

    expect(result).toEqual({ error: "5 Mo maximum." });
    expect(apiCalls()).toHaveLength(0);
  });

  it("requires a session", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(uploadCover(form({ file: png }))).rejects.toThrow(
      "NEXT_REDIRECT",
    );
  });
});

describe("renderPreview", () => {
  it("renders the safe Markdown on the server", async () => {
    const node = await renderPreview(
      "# Titre\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))",
    );

    const html = renderToStaticMarkup(node);
    expect(html).toContain("<h2>Titre</h2>");
    expect(html).not.toContain("<script");
    expect(html).not.toContain("javascript:");
  });

  it("requires a session", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(renderPreview("x")).rejects.toThrow("NEXT_REDIRECT");
  });
});
