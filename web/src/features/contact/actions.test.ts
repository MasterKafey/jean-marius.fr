import { headers } from "next/headers";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { submitContact } from "./actions";
import { INITIAL_CONTACT_STATE } from "./messages";

vi.mock("next/headers", () => ({ headers: vi.fn() }));

function json(status: number, body?: unknown, extra: HeadersInit = {}) {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json", ...extra },
  });
}

/** Instant d'emission du jeton des tests (secondes Unix). */
const ISSUED_AT = 1797076800;
const STALE =
  "La page est restée ouverte longtemps : vérifiez votre message puis renvoyez-le.";

const typed = {
  name: "Claire Martin",
  email: "claire@example.com",
  subject: "Un projet de refonte",
  message: "Bonjour,\nj'ai un projet <script>alert(1)</script> 🙂",
};

function form(fields: Record<string, string> = {}): FormData {
  const data = new FormData();
  const all = { ...typed, website: "", token: "1797076800.sig", ...fields };
  for (const [key, value] of Object.entries(all)) data.set(key, value);
  return data;
}

let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;
let respond: () => Response | Promise<Response>;

function sent(): Request {
  const request = fetchMock.mock.calls[0]?.[0];
  if (!request) throw new Error("no API call");
  return request;
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.stubEnv("CONTACT_PROXY_SECRET", "test-proxy-secret");
  vi.mocked(headers).mockResolvedValue(
    new Headers({ "x-forwarded-for": "10.0.0.1, 203.0.113.7" }) as never,
  );
  respond = () => json(202, { status: "received" });
  fetchMock = vi.fn(async () => respond());
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
  // Une minute apres l'emission du jeton : jeton frais.
  vi.useFakeTimers({ toFake: ["Date"] });
  vi.setSystemTime((ISSUED_AT + 60) * 1000);
});
afterEach(() => {
  vi.useRealTimers();
});

describe("submitContact with a stale form token", () => {
  beforeEach(() => {
    fetchMock.mockImplementation(async (request: Request) =>
      request.url.endsWith("/api/contact/form-token")
        ? json(200, { token: "1797083400.fresh" })
        : respond(),
    );
  });

  function posts(): Request[] {
    return fetchMock.mock.calls
      .map(([request]) => request)
      .filter((request) => request.method === "POST");
  }

  it("still posts a token issued 109 minutes ago", async () => {
    vi.setSystemTime((ISSUED_AT + 109 * 60) * 1000);
    const state = await submitContact(INITIAL_CONTACT_STATE, form());
    expect(posts()).toHaveLength(1);
    expect(state.status).toBe("sent");
  });

  it("does not post a token older than 110 minutes: new token, values kept", async () => {
    vi.setSystemTime((ISSUED_AT + 111 * 60) * 1000);

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(posts()).toHaveLength(0);
    expect(state.status).toBe("failed");
    expect(state.token).toBe("1797083400.fresh");
    expect(state.values).toEqual(typed);
    expect(state.formError).toBe(STALE);
  });

  it("treats an unreadable token as stale", async () => {
    vi.setSystemTime((ISSUED_AT + 111 * 60) * 1000);
    for (const token of ["", "abc.sig", "nodot", "-5.sig", "1797076800."]) {
      fetchMock.mockClear();
      const state = await submitContact(INITIAL_CONTACT_STATE, form({ token }));
      expect(posts()).toHaveLength(0);
      expect(state.formError).toBe(STALE);
    }
  });

  it("waits until the renewed token is 3 s old before giving the form back", async () => {
    vi.useRealTimers();
    vi.useFakeTimers({ toFake: ["Date", "setTimeout"] });
    const now = (ISSUED_AT + 111 * 60) * 1000;
    vi.setSystemTime(now);
    // Jeton renouvele a l'instant meme.
    fetchMock.mockImplementation(async (request: Request) =>
      request.url.endsWith("/api/contact/form-token")
        ? json(200, { token: `${now / 1000}.fresh` })
        : respond(),
    );

    let done = false;
    const pending = submitContact(INITIAL_CONTACT_STATE, form()).then((s) => {
      done = true;
      return s;
    });
    await vi.advanceTimersByTimeAsync(2900);
    expect(done).toBe(false);
    await vi.advanceTimersByTimeAsync(400);
    const state = await pending;

    expect(done).toBe(true);
    expect(state.formError).toBe(STALE);
    expect(posts()).toHaveLength(0);
  });

  it("does not wait when the renewed token is already old enough", async () => {
    vi.useRealTimers();
    vi.useFakeTimers({ toFake: ["Date", "setTimeout"] });
    vi.setSystemTime((ISSUED_AT + 111 * 60) * 1000);

    // Aucun avancement du temps : une attente reelle ferait echouer le test.
    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(state.formError).toBe(STALE);
  });

  it("keeps the renewed token through a 422 resubmit: no loop", async () => {
    vi.setSystemTime((ISSUED_AT + 111 * 60) * 1000);
    const renewed = await submitContact(INITIAL_CONTACT_STATE, form());
    expect(renewed.token).toBe("1797083400.fresh");

    // Le visiteur corrige un champ et renvoie avec le jeton renouvele.
    respond = () =>
      json(422, {
        violations: [{ field: "email", message: "Adresse e-mail invalide." }],
      });
    vi.setSystemTime((ISSUED_AT + 116 * 60) * 1000);
    const refused = await submitContact(
      renewed,
      form({ token: renewed.token ?? "" }),
    );

    expect(posts()).toHaveLength(1);
    expect(await posts()[0]?.clone().json()).toMatchObject({
      token: "1797083400.fresh",
    });
    expect(refused.formError).toBe("Corrigez les champs signalés.");
    expect(refused.token).toBe("1797083400.fresh");

    // Puis un renvoi correct part avec ce meme jeton, sans « page restee ouverte ».
    respond = () => json(202, { status: "received" });
    const sentState = await submitContact(
      refused,
      form({ token: refused.token ?? "" }),
    );
    expect(sentState.status).toBe("sent");
    expect(posts()).toHaveLength(2);
  });

  it("keeps the submitted token on 429 and when the API is down", async () => {
    respond = () => json(429, { error: "too_many_messages", message: "Trop." });
    expect((await submitContact(INITIAL_CONTACT_STATE, form())).token).toBe(
      "1797076800.sig",
    );

    fetchMock.mockRejectedValue(new TypeError("fetch failed"));
    expect((await submitContact(INITIAL_CONTACT_STATE, form())).token).toBe(
      "1797076800.sig",
    );
  });

  it("posts a token issued in the future: the API judges it", async () => {
    vi.setSystemTime((ISSUED_AT - 3600) * 1000);
    const state = await submitContact(INITIAL_CONTACT_STATE, form());
    expect(posts()).toHaveLength(1);
    expect(state.status).toBe("sent");
  });

  it("falls back to the unavailable form when no new token comes", async () => {
    vi.setSystemTime((ISSUED_AT + 111 * 60) * 1000);
    fetchMock.mockRejectedValue(new TypeError("fetch failed"));

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(posts()).toHaveLength(0);
    expect(state.token).toBeNull();
    expect(state.values).toEqual(typed);
    expect(state.formError).toBeNull();
  });
});

describe("submitContact", () => {
  it("posts the form with the client IP and the proxy key", async () => {
    await submitContact(INITIAL_CONTACT_STATE, form());

    const request = sent();
    expect(request.method).toBe("POST");
    expect(request.url).toBe("http://api.test:8080/api/contact");
    expect(request.headers.get("X-Client-Ip")).toBe("203.0.113.7");
    expect(request.headers.get("X-Contact-Proxy-Key")).toBe(
      "test-proxy-secret",
    );
    expect(await request.clone().json()).toEqual({
      ...typed,
      website: "",
      token: "1797076800.sig",
    });
  });

  it("sends the ALTCHA proof when the widget solved it", async () => {
    const proof = "eyJhbGdvcml0aG0iOiJTSEEtMjU2In0=";
    await submitContact(INITIAL_CONTACT_STATE, form({ altcha: proof }));
    expect(await sent().clone().json()).toEqual({
      ...typed,
      website: "",
      token: "1797076800.sig",
      altcha: proof,
    });
  });

  it("omits the ALTCHA proof when the field is missing or empty", async () => {
    await submitContact(INITIAL_CONTACT_STATE, form({ altcha: "" }));
    await submitContact(INITIAL_CONTACT_STATE, form());
    for (const [request] of fetchMock.mock.calls) {
      expect(await request.clone().json()).not.toHaveProperty("altcha");
    }
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it("sends the honeypot as typed: the API decides", async () => {
    await submitContact(
      INITIAL_CONTACT_STATE,
      form({ website: "https://spam.example.com" }),
    );
    expect(await sent().clone().json()).toMatchObject({
      website: "https://spam.example.com",
    });
  });

  it("sends no client IP when x-forwarded-for is missing", async () => {
    vi.mocked(headers).mockResolvedValue(new Headers() as never);
    await submitContact(INITIAL_CONTACT_STATE, form());
    expect(sent().headers.get("X-Client-Ip")).toBeNull();
  });

  it("sends no proxy header when the secret is not set", async () => {
    vi.stubEnv("CONTACT_PROXY_SECRET", "");
    await submitContact(INITIAL_CONTACT_STATE, form());
    expect(sent().headers.get("X-Client-Ip")).toBeNull();
    expect(sent().headers.get("X-Contact-Proxy-Key")).toBeNull();
  });

  it("returns the confirmation on 202, without the typed values", async () => {
    const state = await submitContact(INITIAL_CONTACT_STATE, form());
    expect(state.status).toBe("sent");
    expect(state.values).toEqual({
      name: "",
      email: "",
      subject: "",
      message: "",
    });
    expect(state.errors).toEqual({});
    expect(state.formError).toBeNull();
  });

  it("maps 422 violations to their fields and keeps the values", async () => {
    respond = () =>
      json(422, {
        error: "validation_failed",
        violations: [
          { field: "email", message: "Adresse e-mail invalide." },
          { field: "message", message: "5000 caractères maximum." },
        ],
      });

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(state.status).toBe("failed");
    expect(state.errors).toEqual({
      email: "Adresse e-mail invalide.",
      message: "5000 caractères maximum.",
    });
    expect(state.formError).toBe("Corrigez les champs signalés.");
    expect(state.values).toEqual(typed);
  });

  it("returns the rate limit message on 429 and keeps the values", async () => {
    respond = () =>
      json(
        429,
        {
          error: "too_many_messages",
          message: "Trop de messages envoyés. Réessayez dans une heure.",
        },
        { "Retry-After": "3600" },
      );

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(state.status).toBe("failed");
    expect(state.formError).toBe(
      "Trop de messages envoyés. Réessayez dans une heure.",
    );
    expect(state.values).toEqual(typed);
  });

  it("says the message could not be sent when the API is down", async () => {
    fetchMock.mockRejectedValue(new TypeError("fetch failed"));

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(state.status).toBe("failed");
    expect(state.formError).toBe(
      "Le message n'a pas pu être envoyé. Réessayez dans quelques minutes.",
    );
    expect(state.values).toEqual(typed);
  });

  it("says the same on any unexpected answer, and logs no personal data", async () => {
    respond = () => json(500, { error: "internal" });

    const state = await submitContact(INITIAL_CONTACT_STATE, form());

    expect(state.formError).toBe(
      "Le message n'a pas pu être envoyé. Réessayez dans quelques minutes.",
    );
    expect(state.values).toEqual(typed);
    const logged = JSON.stringify(vi.mocked(console.error).mock.calls);
    expect(logged).not.toContain("claire@example.com");
    expect(logged).not.toContain("Claire Martin");
  });
});
