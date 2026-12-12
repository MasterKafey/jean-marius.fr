import { match } from "path-to-regexp";
import { describe, expect, it } from "vitest";

import { legacyRedirects } from "./legacyRedirects";

// Reproduit la résolution de Next : règles dans l'ordre, chemin entier,
// sensible à la casse, `has` de type query.
function resolve(path: string, query: Record<string, string> = {}) {
  for (const rule of legacyRedirects()) {
    const hasOk = (rule.has ?? []).every((h) => h.key in query);
    if (!hasOk) continue;
    const m = match(rule.source, {
      sensitive: false,
      delimiter: "/",
      strict: true,
      decode: decodeURIComponent,
    })(path);
    if (!m) continue;
    const params = m.params as Record<string, string>;
    const destination = rule.destination.replace(
      /:(\w+)/g,
      (_, k: string) => params[k] ?? "",
    );
    return { destination, statusCode: rule.statusCode };
  }
  return null;
}

const TABLE: [string, string][] = [
  ["/2026/04/18/odin", "/realisations/odin"],
  [
    "/2026/02/23/responsabilite-technique-sans-pouvoir-decisionnel",
    "/articles/responsabilite-technique-sans-pouvoir-decisionnel",
  ],
  ["/2025/03/11/archilan", "/articles/archilan"],
  ["/2025/03/11/discord-bot-template", "/articles"],
  ["/2025/01/11/ma-certification-symfony", "/a-propos"],
  ["/2025/01/03/quest-ce-que-le-randomizer-multi-world", "/articles/archilan"],
  [
    "/2024/12/23/formation-sur-la-programmation-orientee-objet-en-python",
    "/offre",
  ],
  ["/2024/12/18/infrastructure-devops-cle-en-main", "/realisations"],
  ["/category/missions", "/realisations"],
  ["/category/snippets", "/articles"],
  ["/category/non-classe", "/articles"],
  ["/category/evenement", "/articles/archilan"],
  ["/2023/05", "/articles"],
  ["/2023", "/articles"],
  ["/page/2", "/articles"],
  ["/feed", "/articles"],
  ["/comments/feed", "/articles"],
  ["/category/missions/feed", "/articles"],
  ["/author/jean", "/a-propos"],
];

describe("legacyRedirects", () => {
  it.each(TABLE)(
    "%s -> %s, avec et sans barre finale",
    (source, destination) => {
      expect(resolve(source)).toEqual({ destination, statusCode: 301 });
      expect(resolve(`${source}/`)).toEqual({ destination, statusCode: 301 });
    },
  );

  it("renvoie les articles datés inconnus vers /articles", () => {
    expect(resolve("/2023/05/06/inconnu/")).toEqual({
      destination: "/articles",
      statusCode: 301,
    });
  });

  it("redirige /?p=275 vers /articles", () => {
    expect(resolve("/", { p: "275" })).toEqual({
      destination: "/articles",
      statusCode: 301,
    });
  });

  it("retire la barre finale des autres chemins", () => {
    expect(resolve("/offre/")).toEqual({
      destination: "/offre",
      statusCode: 301,
    });
    expect(resolve("/articles/un-slug/")).toEqual({
      destination: "/articles/un-slug",
      statusCode: 301,
    });
  });

  it("laisse passer /_next et /media", () => {
    expect(resolve("/_next/static/x/")).toBeNull();
    expect(resolve("/media/fichier/")).toBeNull();
  });

  it.each([
    "/wp-login.php",
    "/wp-admin/",
    "/xmlrpc.php",
    "/offre",
    "/contact",
    "/",
    "/_next/static/x/",
    "/media/fichier/",
  ])("ne redirige pas %s", (path) => {
    expect(resolve(path)).toBeNull();
    expect(resolve(path.toUpperCase())).toBeNull();
  });

  it("redirige /contact/ vers /contact", () => {
    expect(resolve("/contact/")).toEqual({
      destination: "/contact",
      statusCode: 301,
    });
  });

  it("est insensible a la casse comme Next", () => {
    expect(resolve("/2026/04/18/ODIN/")).toEqual({
      destination: "/realisations/odin",
      statusCode: 301,
    });
  });

  it("utilise statusCode 301 et jamais permanent", () => {
    for (const rule of legacyRedirects()) {
      expect(rule.statusCode).toBe(301);
      expect(rule).not.toHaveProperty("permanent");
    }
  });
});
