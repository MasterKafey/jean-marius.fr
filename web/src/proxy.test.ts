import { NextRequest } from "next/server";
import { describe, expect, it } from "vitest";
import { config, proxy } from "./proxy";

function request(path: string, cookie?: string): NextRequest {
  return new NextRequest(`http://localhost:3000${path}`, {
    headers: cookie ? { cookie } : {},
  });
}

describe("proxy", () => {
  it("redirects to the login with the requested path when the cookie is absent", () => {
    const response = proxy(request("/admin/disponibilite?x=1"));
    expect(response.status).toBe(307);
    const location = new URL(response.headers.get("location") ?? "");
    expect(location.pathname).toBe("/admin/login");
    expect(location.searchParams.get("next")).toBe("/admin/disponibilite?x=1");
  });

  it("redirects /admin itself", () => {
    const response = proxy(request("/admin"));
    expect(new URL(response.headers.get("location") ?? "").pathname).toBe(
      "/admin/login",
    );
  });

  it("lets the login page through", () => {
    const response = proxy(request("/admin/login"));
    expect(response.headers.get("location")).toBeNull();
  });

  it("lets authenticated requests through", () => {
    const response = proxy(request("/admin/disponibilite", "jm_session=abc"));
    expect(response.headers.get("location")).toBeNull();
  });

  it("forwards the requested path to the server, overriding any client value", () => {
    const incoming = new NextRequest(
      "http://localhost:3000/admin/articles?status=draft",
      { headers: { cookie: "jm_session=abc", "x-admin-path": "//evil.com" } },
    );

    const response = proxy(incoming);

    expect(response.headers.get("x-middleware-override-headers")).toContain(
      "x-admin-path",
    );
    expect(response.headers.get("x-middleware-request-x-admin-path")).toBe(
      "/admin/articles?status=draft",
    );
  });

  it("only matches /admin", () => {
    expect(config.matcher).toEqual(["/admin", "/admin/:path*"]);
  });
});
