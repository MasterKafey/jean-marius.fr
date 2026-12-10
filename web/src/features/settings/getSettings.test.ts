import { beforeEach, describe, expect, it, vi } from "vitest";
import { getSettings } from "./getSettings";

let route: (request: Request) => Response;
let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  route = () =>
    new Response(JSON.stringify({ agentCanPublish: true }), {
      status: 200,
      headers: { "Content-Type": "application/json" },
    });
  fetchMock = vi.fn(async (request: Request) => route(request));
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("getSettings", () => {
  it("reads the settings fresh with the token", async () => {
    expect(await getSettings("tok")).toEqual({ agentCanPublish: true });
    const request = fetchMock.mock.calls[0]?.[0];
    expect(request?.url).toBe("http://api.test:8080/api/admin/settings");
    expect(request?.headers.get("Authorization")).toBe("Bearer tok");
    expect(request?.cache).toBe("no-store");
  });

  it("gives null on a failure, never a guessed value", async () => {
    route = () => new Response(null, { status: 500 });
    expect(await getSettings("tok")).toBeNull();
    route = () => {
      throw new TypeError("fetch failed");
    };
    expect(await getSettings("tok")).toBeNull();
  });
});
