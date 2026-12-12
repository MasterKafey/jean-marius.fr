import { afterEach, describe, expect, it, vi } from "vitest";
import { canonical, isIndexable, pageMetadata, siteUrl } from "./siteConfig";

afterEach(() => {
  vi.unstubAllEnvs();
});

describe("siteUrl", () => {
  it("retire la barre finale et ne garde que l'origine", () => {
    vi.stubEnv("SITE_URL", "https://jean-marius.fr/");
    expect(siteUrl()).toBe("https://jean-marius.fr");
  });

  it("lève une erreur en production sans SITE_URL", () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("SITE_URL", "");
    expect(() => siteUrl()).toThrow(/SITE_URL/);
  });

  it("lève une erreur en production avec une valeur qui n'est pas une URL", () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("SITE_URL", "pas-une-url");
    expect(() => siteUrl()).toThrow(/SITE_URL/);
  });

  it("refuse une URL qui n'est pas http(s)", () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("SITE_URL", "javascript:alert(1)");
    expect(() => siteUrl()).toThrow(/SITE_URL/);
  });

  it("se rabat sur localhost hors production", () => {
    vi.stubEnv("NODE_ENV", "development");
    vi.stubEnv("SITE_URL", "");
    expect(siteUrl()).toBe("http://localhost:3000");
  });
});

describe("canonical", () => {
  it("construit une URL absolue sans barre finale", () => {
    vi.stubEnv("SITE_URL", "https://jean-marius.fr/");
    expect(canonical("/offre")).toBe("https://jean-marius.fr/offre");
    expect(canonical("/offre/")).toBe("https://jean-marius.fr/offre");
  });

  it("garde la barre pour la racine", () => {
    vi.stubEnv("SITE_URL", "https://jean-marius.fr/");
    expect(canonical("/")).toBe("https://jean-marius.fr/");
  });
});

describe("pageMetadata", () => {
  it("ajoute la canonique sans perdre le reste", () => {
    vi.stubEnv("SITE_URL", "https://jean-marius.fr");
    expect(pageMetadata("/offre", { title: "Offre" })).toEqual({
      title: "Offre",
      alternates: { canonical: "https://jean-marius.fr/offre" },
    });
  });
});

describe("isIndexable", () => {
  it.each([
    [undefined, false],
    ["", false],
    ["1", false],
    ["TRUE", false],
    ["false", false],
    ["true", true],
  ])("SITE_INDEXABLE=%s donne %s", (value, expected) => {
    vi.stubEnv("SITE_INDEXABLE", value);
    expect(isIndexable()).toBe(expected);
  });
});
