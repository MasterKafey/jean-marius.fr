import { readFileSync } from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";

// L'apercu de l'admin (page blanche) charge Markdown.module.css. Les jetons
// de styles/tokens.css sont ceux du theme sombre du site : une regle lue par
// l'admin qui les emploierait rendrait des liens violet clair sur blanc.
const css = readFileSync(
  path.resolve(import.meta.dirname, "Markdown.module.css"),
  "utf8",
).replace(/\/\*[\s\S]*?\*\//g, "");

const rules = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map((match) => ({
  selector: (match[1] ?? "").trim(),
  body: match[2] ?? "",
}));

describe("Markdown.module.css", () => {
  it("ne lit les jetons du site que sous .site-shell", () => {
    const leaking = rules.filter(
      (rule) =>
        /var\(--(?!font-)/.test(rule.body) &&
        !rule.selector.startsWith(":global(.site-shell)"),
    );

    expect(rules.length).toBeGreaterThan(10);
    expect(leaking.map((rule) => rule.selector)).toEqual([]);
  });

  it("garde des liens contrastes sur la page blanche de l'admin", () => {
    const link = rules.find((rule) => rule.selector === ".markdown a");

    expect(link?.body).toContain("color: #4b36c9");
  });
});
