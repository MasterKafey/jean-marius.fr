import { readFile } from "node:fs/promises";
import { afterEach, describe, expect, it, vi } from "vitest";
import { loadFont } from "./ShareImage";

vi.mock("node:fs/promises", async (importOriginal) => {
  const actual = await importOriginal<typeof import("node:fs/promises")>();
  return { ...actual, readFile: vi.fn(actual.readFile) };
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe("share image font", () => {
  it("loads the committed IBM Plex Sans file", async () => {
    const font = await loadFont();
    expect(font).not.toBeNull();
    // Signature d'un fichier TrueType : 0x00010000.
    expect(font?.readUInt32BE(0)).toBe(0x00010000);
  });

  it("logs the failure server-side and falls back when the font is missing", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {});
    vi.mocked(readFile).mockRejectedValueOnce(new Error("ENOENT"));
    expect(await loadFont()).toBeNull();
    expect(error).toHaveBeenCalledWith(
      expect.stringContaining("police de l'image de partage"),
      expect.any(Error),
    );
  });
});
