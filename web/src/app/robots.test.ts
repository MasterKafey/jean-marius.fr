import { afterEach, describe, expect, it, vi } from "vitest";

vi.mock("next/server", () => ({ connection: () => Promise.resolve() }));

import robots from "./robots";

afterEach(() => {
  vi.unstubAllEnvs();
});

describe("robots", () => {
  it("interdit tout sans SITE_INDEXABLE, mais annonce le sitemap", async () => {
    vi.stubEnv("SITE_URL", "https://exemple.test");
    vi.stubEnv("SITE_INDEXABLE", "");
    expect(await robots()).toEqual({
      rules: { userAgent: "*", disallow: "/" },
      sitemap: "https://exemple.test/sitemap.xml",
    });
  });

  it("autorise le site mais pas /admin ni /api avec SITE_INDEXABLE=true", async () => {
    vi.stubEnv("SITE_URL", "https://exemple.test");
    vi.stubEnv("SITE_INDEXABLE", "true");
    expect(await robots()).toEqual({
      rules: { userAgent: "*", allow: "/", disallow: ["/admin", "/api"] },
      sitemap: "https://exemple.test/sitemap.xml",
    });
  });
});
