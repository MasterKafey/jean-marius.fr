import { headers } from "next/headers";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { GET } from "./route";

vi.mock("next/headers", () => ({ headers: vi.fn() }));

const CHALLENGE = {
  algorithm: "SHA-256",
  challenge: "a".repeat(64),
  maxnumber: 50000,
  salt: "3f1c0e8a9b2d4c6e8f0a1b2c?expires=1797077400&",
  signature: "b".repeat(64),
};

function json(status: number, body: unknown, extra: HeadersInit = {}) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json", ...extra },
  });
}

let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;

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
  fetchMock = vi.fn(async () => json(200, CHALLENGE));
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("GET /contact/challenge", () => {
  it("relays the API challenge, never cached", async () => {
    const response = await GET();

    expect(sent().method).toBe("GET");
    expect(sent().url).toBe("http://api.test:8080/api/contact/challenge");
    expect(response.status).toBe(200);
    expect(response.headers.get("Cache-Control")).toBe("no-store");
    expect(await response.json()).toEqual(CHALLENGE);
  });

  it("forwards the visitor IP with the proxy key: one quota per visitor", async () => {
    await GET();

    expect(sent().headers.get("X-Client-Ip")).toBe("203.0.113.7");
    expect(sent().headers.get("X-Contact-Proxy-Key")).toBe("test-proxy-secret");
  });

  it("forwards no client IP without the proxy secret", async () => {
    vi.stubEnv("CONTACT_PROXY_SECRET", "");
    await GET();

    expect(sent().headers.get("X-Client-Ip")).toBeNull();
    expect(sent().headers.get("X-Contact-Proxy-Key")).toBeNull();
  });

  it("gives up after 5 seconds", async () => {
    const timeout = vi.spyOn(AbortSignal, "timeout");
    await GET();

    expect(timeout).toHaveBeenCalledWith(5000);
    expect(sent().signal.aborted).toBe(false);
  });

  it("answers 503 when the API does not respond", async () => {
    fetchMock.mockRejectedValue(new DOMException("timeout", "TimeoutError"));

    const response = await GET();

    expect(response.status).toBe(503);
    expect(response.headers.get("Cache-Control")).toBe("no-store");
  });

  it("relays the rate limit of the API", async () => {
    const tooMany = {
      error: "too_many_challenges",
      message: "Trop de demandes. Réessayez dans une heure.",
    };
    fetchMock.mockResolvedValue(json(429, tooMany, { "Retry-After": "1800" }));

    const response = await GET();

    expect(response.status).toBe(429);
    expect(response.headers.get("Cache-Control")).toBe("no-store");
    expect(response.headers.get("Retry-After")).toBe("1800");
    expect(await response.json()).toEqual(tooMany);
  });

  it("answers 503 on any other API answer", async () => {
    fetchMock.mockResolvedValue(json(500, { error: "boom" }));

    const response = await GET();

    expect(response.status).toBe(503);
    expect(console.error).toHaveBeenCalledWith(
      "contact challenge relay: unexpected API response (500)",
    );
  });
});
