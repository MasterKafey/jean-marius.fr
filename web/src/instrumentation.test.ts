import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { register } from "./instrumentation";

const exit = vi.fn();

beforeEach(() => {
  vi.spyOn(process, "exit").mockImplementation(exit as never);
  vi.spyOn(console, "error").mockImplementation(() => {});
});
afterEach(() => {
  vi.unstubAllEnvs();
  vi.restoreAllMocks();
  exit.mockClear();
});

describe("register", () => {
  it("refuse de démarrer en production sans SITE_URL", async () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("NEXT_RUNTIME", "nodejs");
    vi.stubEnv("SITE_URL", "");
    await expect(register()).rejects.toThrow(/Démarrage refusé.*SITE_URL/);
    expect(exit).toHaveBeenCalledWith(1);
  });

  it("refuse de démarrer en production avec une SITE_URL invalide", async () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("NEXT_RUNTIME", "nodejs");
    vi.stubEnv("SITE_URL", "pas une url");
    await expect(register()).rejects.toThrow(/Démarrage refusé/);
  });

  it("démarre en production avec une SITE_URL valide", async () => {
    vi.stubEnv("NODE_ENV", "production");
    vi.stubEnv("NEXT_RUNTIME", "nodejs");
    vi.stubEnv("SITE_URL", "https://jean-marius.fr");
    await expect(register()).resolves.toBeUndefined();
    expect(exit).not.toHaveBeenCalled();
  });

  it("démarre en développement sans SITE_URL", async () => {
    vi.stubEnv("NODE_ENV", "development");
    vi.stubEnv("NEXT_RUNTIME", "nodejs");
    vi.stubEnv("SITE_URL", "");
    await expect(register()).resolves.toBeUndefined();
    expect(exit).not.toHaveBeenCalled();
  });
});
