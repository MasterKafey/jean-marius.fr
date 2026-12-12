import { beforeEach, describe, expect, it, vi } from "vitest";
import {
  countUnreadMessages,
  getContactMessage,
  listContactMessages,
} from "./adminReads";
import { MESSAGE_ID, messageView } from "./fixtures";

let route: (request: Request) => Response;

function json(status: number, body?: unknown): Response {
  return new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

beforeEach(() => {
  vi.stubEnv("API_INTERNAL_URL", "http://api.test:8080");
  vi.stubGlobal(
    "fetch",
    vi.fn(async (request: Request) => route(request)),
  );
  vi.spyOn(console, "error").mockImplementation(() => {});
});

describe("messages reads", () => {
  it("lists in the API order", async () => {
    route = () =>
      json(200, [messageView(), messageView({ id: "x", name: "Autre" })]);
    const list = await listContactMessages("tok");
    expect(Array.isArray(list) && list.map((m) => m.name)).toEqual([
      "Claire Martin",
      "Autre",
    ]);
  });

  it("asks the API for spam only when a statut is given", async () => {
    const urls: string[] = [];
    route = (request) => {
      urls.push(request.url);
      return json(200, []);
    };
    await listContactMessages("tok");
    await listContactMessages("tok", "indesirable");
    expect(urls[0]).not.toContain("statut");
    expect(urls[1]).toContain("statut=indesirable");
  });

  it("maps 403 to forbidden and 5xx to null", async () => {
    route = () => json(403, { error: "forbidden" });
    expect(await listContactMessages("tok")).toBe("forbidden");
    expect(await getContactMessage("tok", MESSAGE_ID)).toBe("forbidden");
    route = () => json(500, {});
    expect(await listContactMessages("tok")).toBeNull();
  });

  it("maps 404 to not_found", async () => {
    route = () => json(404, { error: "not_found" });
    expect(await getContactMessage("tok", MESSAGE_ID)).toBe("not_found");
  });

  it("reads the unread count, null when it fails", async () => {
    route = () => json(200, { count: 3 });
    expect(await countUnreadMessages("tok")).toBe(3);
    route = () => json(500, {});
    expect(await countUnreadMessages("tok")).toBeNull();
    route = () => {
      throw new Error("down");
    };
    expect(await countUnreadMessages("tok")).toBeNull();
  });
});
