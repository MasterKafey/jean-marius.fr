import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { INITIAL_LIFECYCLE_STATE } from "@/features/articles/messages";
import { decidePageRevision, savePage } from "./actions";
import {
  CONFLICT_MESSAGE,
  FIX_FIELDS_MESSAGE,
  FORBIDDEN_MESSAGE,
  INITIAL_PAGE_FORM_STATE,
  PAGE_SAVED_MESSAGE,
  REVISION_SAVED_MESSAGE,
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

const A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";
const UUID_V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

const content = {
  seoTitle: null,
  description: "Offre",
  blocks: [
    { id: A, type: "rich_text", title: null, body: "Un" },
    { id: B, type: "rich_text", title: null, body: "Deux" },
  ],
};

function page(overrides: Record<string, unknown> = {}) {
  return {
    key: "offre",
    label: "Offre",
    version: 4,
    content,
    pendingRevision: null,
    updatedAt: "2026-12-10T09:00:00+01:00",
    ...overrides,
  };
}

let role = "owner";
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let apiRoute: (request: Request) => Response;

function apiCalls(): Request[] {
  return fetchMock.mock.calls
    .map(([request]) => request)
    .filter((request) => !request.url.endsWith("/api/admin/me"));
}

async function sent(): Promise<{
  version: number;
  asRevision: boolean;
  changes: { blocks: { id: string; type: string }[] };
}> {
  const request = apiCalls()[0];
  if (!request) throw new Error("no API call");
  return request.clone().json();
}

function form(fields: Record<string, string> = {}): FormData {
  const data = new FormData();
  const all: Record<string, string> = {
    key: "offre",
    version: "4",
    seoTitle: "",
    description: "Offre",
    "blocks.0.id": A,
    "blocks.0.type": "rich_text",
    "blocks.0.title": "",
    "blocks.0.body": "Un",
    "blocks.1.id": B,
    "blocks.1.type": "rich_text",
    "blocks.1.title": "",
    "blocks.1.body": "Deux",
    ...fields,
  };
  for (const [key, value] of Object.entries(all)) data.set(key, value);
  return data;
}

beforeEach(() => {
  role = "owner";
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.mocked(cookies).mockResolvedValue({
    get: vi.fn(() => ({ name: "jm_session", value: "tok" })),
    delete: vi.fn(),
  } as never);
  vi.mocked(headers).mockResolvedValue(new Headers() as never);
  apiRoute = () => json(200, { outcome: "applied", page: page() });
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("savePage", () => {
  it("puts the rebuilt page with the rendered version and reports Page enregistrée.", async () => {
    const state = await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ intent: "save" }),
    );

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe("http://api.test:8080/api/admin/pages/offre");
    expect(await sent()).toEqual({
      version: 4,
      asRevision: false,
      changes: content,
    });
    expect(state.message).toBe(PAGE_SAVED_MESSAGE);
    expect(state.snapshot).toEqual({ version: 4, content, saved: true });
    expect(state.nonce).toEqual(expect.any(String));
    expect(revalidatePath).toHaveBeenCalledWith("/admin/pages/offre");
  });

  it("Monter sends the swapped list, ids kept", async () => {
    await savePage(INITIAL_PAGE_FORM_STATE, form({ intent: "up:1" }));
    expect((await sent()).changes.blocks.map((block) => block.id)).toEqual([
      B,
      A,
    ]);
  });

  it("Supprimer le bloc sends the list without it", async () => {
    await savePage(INITIAL_PAGE_FORM_STATE, form({ intent: "delete:0" }));
    expect((await sent()).changes.blocks.map((block) => block.id)).toEqual([B]);
  });

  it("Ajouter un bloc gives the new block a fresh UUID on the server", async () => {
    await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ intent: "add", newBlockType: "faq" }),
    );
    const blocks = (await sent()).changes.blocks;
    expect(blocks).toHaveLength(3);
    expect(blocks[2]).toMatchObject({ type: "faq", title: "", items: [] });
    expect(blocks[2]?.id).toMatch(UUID_V4);
  });

  it("sends asRevision when Jean ticks Proposer comme révision", async () => {
    await savePage(INITIAL_PAGE_FORM_STATE, form({ asRevision: "on" }));
    expect((await sent()).asRevision).toBe(true);
  });

  it("revision_saved outcome shows the revision message; the agent edits the revision", async () => {
    role = "agent";
    const proposed = { ...content, description: "Proposée" };
    apiRoute = () =>
      json(200, {
        outcome: "revision_saved",
        page: page({
          version: 5,
          pendingRevision: {
            content: proposed,
            authorRole: "agent",
            createdAt: "2026-12-10T09:30:00+01:00",
            changedFields: ["description"],
          },
        }),
      });

    const state = await savePage(INITIAL_PAGE_FORM_STATE, form());

    expect(state.message).toBe(REVISION_SAVED_MESSAGE);
    expect(state.snapshot).toEqual({
      version: 5,
      content: proposed,
      saved: true,
    });
  });

  it("409 shows reload message and keeps the input", async () => {
    apiRoute = () => json(409, { error: { code: "conflict" } });

    const state = await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ "blocks.0.body": "Saisie" }),
    );

    expect(state.formError).toBe(CONFLICT_MESSAGE);
    expect(state.conflict).toBe(true);
    expect(state.snapshot?.saved).toBe(false);
    expect(state.snapshot?.content.blocks[0]).toMatchObject({ body: "Saisie" });
  });

  it("409 revision_pending explains that a revision is already waiting", async () => {
    apiRoute = () =>
      json(409, {
        error: "revision_pending",
        message:
          "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord.",
      });

    const state = await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ asRevision: "on", "blocks.0.body": "Saisie" }),
    );

    expect(state.formError).toBe(
      "Une révision est déjà en attente : approuvez-la ou refusez-la d'abord.",
    );
    expect(state.snapshot?.content.blocks[0]).toMatchObject({ body: "Saisie" });
  });

  it("403 gives the owner-only message", async () => {
    apiRoute = () => json(403, { error: { code: "forbidden" } });
    const state = await savePage(INITIAL_PAGE_FORM_STATE, form());
    expect(state.formError).toBe(FORBIDDEN_MESSAGE);
  });

  it("maps 422 violations to the block id, on the submitted (moved) list", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          { field: "description", message: "160 caractères maximum." },
          { field: "blocks[0].body", message: "Ce champ est obligatoire." },
          { field: "blocks[1].items[0].title", message: "Trop long." },
          { field: "blocks", message: "30 éléments maximum." },
        ],
      });

    const state = await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ intent: "up:1" }),
    );

    expect(state.errors).toEqual({ description: "160 caractères maximum." });
    // Apres « Monter », blocks[0] est B : l'erreur suit le bloc, pas l'index.
    expect(state.blockErrors).toEqual({
      [B]: { body: "Ce champ est obligatoire." },
      [A]: { "items.0.title": "Trop long." },
    });
    expect(state.formError).toBe("30 éléments maximum.");
    expect(state.snapshot?.content.blocks.map((block) => block.id)).toEqual([
      B,
      A,
    ]);
  });

  it("only field errors: the alert says to fix the flagged fields", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          { field: "blocks[0].body", message: "Ce champ est obligatoire." },
        ],
      });
    const state = await savePage(INITIAL_PAGE_FORM_STATE, form());
    expect(state.formError).toBe(FIX_FIELDS_MESSAGE);
  });

  it("refuses an unknown page key without calling the API", async () => {
    const state = await savePage(
      INITIAL_PAGE_FORM_STATE,
      form({ key: "../settings" }),
    );
    expect(state.formError).not.toBeNull();
    expect(apiCalls()).toHaveLength(0);
  });
});

describe("decidePageRevision", () => {
  function decision(intent: string): FormData {
    const data = new FormData();
    data.set("key", "offre");
    data.set("version", "7");
    data.set("intent", intent);
    return data;
  }

  it.each([
    ["approve", "validee"],
    ["reject", "rejetee"],
  ])("%s posts the version and returns to the page", async (intent, flag) => {
    apiRoute = () => json(200, page());

    await expect(
      decidePageRevision(INITIAL_LIFECYCLE_STATE, decision(intent)),
    ).rejects.toThrow("NEXT_REDIRECT");

    const request = apiCalls()[0];
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/pages/offre/revision/${intent}`,
    );
    expect(await request?.clone().json()).toEqual({ version: 7 });
    expect(redirect).toHaveBeenCalledWith(
      `/admin/pages/offre?revision=${flag}`,
    );
  });

  it("403 for the agent gives the owner-only message", async () => {
    apiRoute = () => json(403, { error: { code: "forbidden" } });
    const state = await decidePageRevision(
      INITIAL_LIFECYCLE_STATE,
      decision("approve"),
    );
    expect(state.formError).toBe(FORBIDDEN_MESSAGE);
  });

  it("409 offers the reload", async () => {
    apiRoute = () => json(409, { error: { code: "conflict" } });
    const state = await decidePageRevision(
      INITIAL_LIFECYCLE_STATE,
      decision("reject"),
    );
    expect(state).toMatchObject({
      formError: CONFLICT_MESSAGE,
      conflict: true,
    });
  });
});
