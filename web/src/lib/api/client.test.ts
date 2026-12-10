import { describe, expect, it, vi } from "vitest";
import { adminApi, publicApi } from "./client";

function stubFetch() {
  const fetchMock = vi.fn<(request: Request) => Promise<Response>>(
    async () =>
      new Response(JSON.stringify({}), {
        status: 200,
        headers: { "Content-Type": "application/json" },
      }),
  );
  vi.stubGlobal("fetch", fetchMock);
  return fetchMock;
}

function firstRequest(fetchMock: ReturnType<typeof stubFetch>): Request {
  const request = fetchMock.mock.calls[0]?.[0];
  if (!request) {
    throw new Error("fetch was not called");
  }
  return request;
}

describe("api client", () => {
  it("adminApi sends bearer header", async () => {
    vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
    const fetchMock = stubFetch();

    await adminApi("jm_x").GET("/api/admin/me");

    const request = firstRequest(fetchMock);
    expect(request.url).toBe("http://api.test:8080/api/admin/me");
    expect(request.headers.get("Authorization")).toBe("Bearer jm_x");
  });

  it("publicApi sends no authorization header", async () => {
    vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
    const fetchMock = stubFetch();

    await publicApi.GET("/api/availability");

    const request = firstRequest(fetchMock);
    expect(request.url).toBe("http://api.test:8080/api/availability");
    expect(request.headers.has("Authorization")).toBe(false);
  });

  it("fails clearly when API_INTERNAL_URL is unset", async () => {
    vi.stubEnv("API_INTERNAL_URL", "");
    stubFetch();

    await expect(publicApi.GET("/api/availability")).rejects.toThrow(
      "API_INTERNAL_URL",
    );
    expect(() => adminApi("jm_x")).toThrow("API_INTERNAL_URL");
  });
});
