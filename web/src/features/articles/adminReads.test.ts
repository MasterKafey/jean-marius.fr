import { beforeEach, describe, expect, it, vi } from "vitest";
import {
  getAdminArticle,
  getAgentCanPublish,
  listAdminArticles,
} from "./adminReads";

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

let fetchMock: ReturnType<
  typeof vi.fn<(request: Request) => Promise<Response>>
>;

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  fetchMock = vi.fn(async () => json(200, []));
  vi.stubGlobal("fetch", fetchMock);
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("adminReads", () => {
  it("lists with the bearer token and the status filter", async () => {
    await expect(listAdminArticles("tok", "draft")).resolves.toEqual([]);
    const request = fetchMock.mock.calls[0]?.[0];
    expect(request?.url).toBe(
      "http://api.test:8080/api/admin/articles?status=draft",
    );
    expect(request?.headers.get("Authorization")).toBe("Bearer tok");
  });

  it("tells a missing article from a failure", async () => {
    fetchMock.mockResolvedValueOnce(json(404, { error: "not_found" }));
    await expect(getAdminArticle("tok", "x")).resolves.toBe("not_found");
    expect(console.error).not.toHaveBeenCalled();

    fetchMock.mockResolvedValueOnce(json(500, { error: "x" }));
    await expect(getAdminArticle("tok", "x")).resolves.toBeNull();
    expect(console.error).toHaveBeenCalledTimes(1);
  });

  it("reads agentCanPublish, and hides Publier when the setting cannot be read", async () => {
    fetchMock.mockResolvedValueOnce(json(200, { agentCanPublish: true }));
    await expect(getAgentCanPublish("tok")).resolves.toBe(true);
    expect(fetchMock.mock.calls[0]?.[0].url).toBe(
      "http://api.test:8080/api/admin/settings",
    );

    fetchMock.mockRejectedValueOnce(new TypeError("fetch failed"));
    await expect(getAgentCanPublish("tok")).resolves.toBe(false);
  });
});
