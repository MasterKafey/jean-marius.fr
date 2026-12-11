import { describe, expect, it } from "vitest";
import { safeImageUrl } from "./markdownUrls";

const MEDIA = "/media/0123456789abcdef0123456789abcdef";

describe("safeImageUrl", () => {
  it.each([[`${MEDIA}.jpg`], [`${MEDIA}.png`], [`${MEDIA}.webp`]])(
    "keeps the site media %s",
    (url) => {
      expect(safeImageUrl(url)).toBe(url);
    },
  );

  it("safeImageUrl rejects https and unknown paths", () => {
    for (const url of [
      "https://cdn.test/a.png",
      `https://jean-marius.fr${MEDIA}.png`,
      "http://insecure.test/x.png",
      "//evil.test/a.png",
      "/autre/chemin.png",
      "/media/",
      "/media/autre.png",
      `${MEDIA}.gif`,
      `${MEDIA}.svg`,
      `${MEDIA.toUpperCase()}.png`,
      `${MEDIA}0.png`,
      `${MEDIA}.png?x=1`,
      `${MEDIA}.png#a`,
      `${MEDIA}.png\n`,
      ` ${MEDIA}.png`,
      `/media/../${MEDIA}.png`,
      `media/0123456789abcdef0123456789abcdef.png`,
      "javascript:alert(1)",
      "data:image/svg+xml;base64,AAAA",
      "",
    ]) {
      expect(safeImageUrl(url), JSON.stringify(url)).toBe("");
    }
  });
});
