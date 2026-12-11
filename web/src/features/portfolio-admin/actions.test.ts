import { beforeEach, describe, expect, it, vi } from "vitest";
import { revalidatePath } from "next/cache";
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { saveCaseStudy } from "./actions";
import { CASE_STUDY_ID as ID, caseStudyView, MEDIA_ID } from "./fixtures";
import { INITIAL_CASE_STUDY_STATE } from "./messages";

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
  version: "4",
  title: "Plateforme ArchiLAN",
  seoTitle: "",
  slug: "plateforme-archilan",
  description: "Une description.",
  client: "ArchiLAN",
  period: "",
  role: "",
  summary: "Un résumé.",
  body: "# Corps",
  stack: "PHP\r\nNext.js",
  coverMediaId: MEDIA_ID,
  coverAlt: "Un schéma",
  "figures.0.value": "86,84",
  "figures.0.unit": "%",
  "figures.0.label": "Couverture",
  "figures.0.asOf": "2026-11-30",
  "figures.0.sourceUrl": "",
  "figures.1.value": "",
  "figures.1.unit": "",
  "figures.1.label": "",
  "figures.1.asOf": "",
  "figures.1.sourceUrl": "",
  "links.0.label": "Le site",
  "links.0.href": "https://archilan.fr",
  "links.1.label": "",
  "links.1.href": "",
};

const expectedContent = {
  title: "Plateforme ArchiLAN",
  seoTitle: null,
  slug: "plateforme-archilan",
  description: "Une description.",
  client: "ArchiLAN",
  period: null,
  role: null,
  summary: "Un résumé.",
  body: "# Corps",
  stack: ["PHP", "Next.js"],
  figures: [
    {
      value: 86.84,
      unit: "%",
      approximate: false,
      label: "Couverture",
      asOf: "2026-11-30",
      sourceUrl: null,
    },
  ],
  coverMediaId: MEDIA_ID,
  coverAlt: "Un schéma",
  links: [{ label: "Le site", href: "https://archilan.fr" }],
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
  apiRoute = () =>
    json(200, { outcome: "applied", caseStudy: caseStudyView({ version: 5 }) });
  fetchMock = vi.fn(async (request: Request) =>
    request.url.endsWith("/api/admin/me")
      ? json(200, { id: "1", email: "jean@example.test", role })
      : apiRoute(request),
  );
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("saveCaseStudy", () => {
  it("puts the full content with the rendered version", async () => {
    const result = await saveCaseStudy(
      INITIAL_CASE_STUDY_STATE,
      form({ ...filled, asRevision: "on" }),
    );

    const request = apiCalls()[0];
    expect(request?.method).toBe("PUT");
    expect(request?.url).toBe(
      `http://api.test:8080/api/admin/case-studies/${ID}`,
    );
    expect(await sentJson()).toEqual({
      version: 4,
      changes: expectedContent,
      asRevision: true,
    });
    expect(result.message).toBe("Étude de cas enregistrée.");
    expect(result.caseStudy?.version).toBe(5);
    expect(result.caseStudy?.values.figures[0]?.value).toBe("86,84");
    expect(revalidatePath).toHaveBeenCalledWith(`/admin/realisations/${ID}`);
  });

  it.each([
    [
      "revision_saved",
      "Modification enregistrée comme révision : Jean doit la valider.",
    ],
    ["unchanged", "Aucune modification."],
  ])("announces the %s outcome", async (outcome, message) => {
    apiRoute = () => json(200, { outcome, caseStudy: caseStudyView() });

    const result = await saveCaseStudy(INITIAL_CASE_STUDY_STATE, form(filled));

    expect(result.message).toBe(message);
  });

  it("creates a draft without slug, then opens it", async () => {
    apiRoute = () => json(201, caseStudyView());

    await expect(
      saveCaseStudy(
        INITIAL_CASE_STUDY_STATE,
        form({ ...filled, id: "", version: "", slug: " " }),
      ),
    ).rejects.toThrow("NEXT_REDIRECT");

    const request = apiCalls()[0];
    expect(request?.method).toBe("POST");
    expect(request?.url).toBe("http://api.test:8080/api/admin/case-studies");
    const sent = (await sentJson()) as Record<string, unknown>;
    expect(sent).not.toHaveProperty("slug");
    expect(sent).toEqual({ ...expectedContent, slug: undefined });
    expect(redirect).toHaveBeenCalledWith(`/admin/realisations/${ID}?cree=1`);
  });

  it("sends a non-numeric figure value as typed and shows « Valeur invalide. » under it", async () => {
    apiRoute = () =>
      json(422, {
        violations: [
          { field: "figures[0].value", message: "Valeur invalide." },
          { field: "links[0].href", message: "Lien invalide." },
          { field: "stack[1]", message: "40 caractères maximum." },
        ],
      });

    const result = await saveCaseStudy(
      INITIAL_CASE_STUDY_STATE,
      form({ ...filled, "figures.0.value": "beaucoup" }),
    );

    const sent = (await sentJson()) as {
      changes: { figures: { value: unknown }[] };
    };
    expect(sent.changes.figures[0]?.value).toBe("beaucoup");
    expect(result.errors).toEqual({
      "figures[0].value": "Valeur invalide.",
      "links[0].href": "Lien invalide.",
      "stack[1]": "40 caractères maximum.",
    });
    expect(result.formError).toBe("Corrigez les champs signalés.");
  });

  it.each([
    [
      "figures",
      "figures[1].asOf",
      "figures[2].asOf",
      "La date ne peut pas être dans le futur.",
    ],
    ["links", "links[0].href", "links[1].href", "Lien invalide."],
  ])(
    "puts a %s violation under the fieldset it came from when a blank item before it was dropped",
    async (_list, apiPath, formPath, message) => {
      apiRoute = () => json(422, { violations: [{ field: apiPath, message }] });

      const result = await saveCaseStudy(
        INITIAL_CASE_STUDY_STATE,
        form({
          ...filled,
          // Chiffre 2 vide (retire), chiffre 3 envoye a l'index 1.
          "figures.2.value": "3",
          "figures.2.unit": "",
          "figures.2.label": "Troisième",
          "figures.2.asOf": "2099-01-01",
          "figures.2.sourceUrl": "",
          // Lien 1 vide (retire), lien 2 envoye a l'index 0.
          "links.0.label": "",
          "links.0.href": "",
          "links.1.label": "Le site",
          "links.1.href": "ftp://archilan.fr",
        }),
      );

      const sent = (await sentJson()) as {
        changes: { figures: { label: string }[]; links: unknown[] };
      };
      expect(sent.changes.figures.map((f) => f.label)).toEqual([
        "Couverture",
        "Troisième",
      ]);
      expect(sent.changes.links).toHaveLength(1);
      expect(result.errors).toEqual({ [formPath]: message });
    },
  );

  it("puts a violation outside the form in the alert", async () => {
    apiRoute = () =>
      json(422, {
        violations: [{ field: "version", message: "Version invalide." }],
      });

    const result = await saveCaseStudy(INITIAL_CASE_STUDY_STATE, form(filled));

    expect(result.errors).toEqual({});
    expect(result.formError).toBe("Version invalide.");
  });

  it("409 offers to reload, 403 says it is Jean's", async () => {
    apiRoute = () => json(409, { error: "conflict" });
    const conflict = await saveCaseStudy(
      INITIAL_CASE_STUDY_STATE,
      form(filled),
    );
    expect(conflict.conflict).toBe(true);
    expect(conflict.formError).toBe(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );

    apiRoute = () => json(403, { error: "forbidden" });
    const forbidden = await saveCaseStudy(
      INITIAL_CASE_STUDY_STATE,
      form(filled),
    );
    expect(forbidden.formError).toBe("Action réservée au compte de Jean.");
  });

  it("the agent gets back the pending revision as form values", async () => {
    role = "agent";
    const revision = {
      content: { ...caseStudyView().content, title: "Proposé" },
      authorRole: "agent",
      createdAt: "2026-12-10T09:30:00+01:00",
      changedFields: ["title"],
    };
    apiRoute = () =>
      json(200, {
        outcome: "revision_saved",
        caseStudy: caseStudyView({
          status: "published",
          pendingRevision: revision,
        }),
      });

    const result = await saveCaseStudy(INITIAL_CASE_STUDY_STATE, form(filled));

    expect(result.caseStudy?.values.title).toBe("Proposé");
  });

  it("requires a session", async () => {
    jar.get.mockReturnValue(undefined);

    await expect(
      saveCaseStudy(INITIAL_CASE_STUDY_STATE, form(filled)),
    ).rejects.toThrow("NEXT_REDIRECT");
    expect(apiCalls()).toHaveLength(0);
  });
});
