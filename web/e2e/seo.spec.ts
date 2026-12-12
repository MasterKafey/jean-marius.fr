import { expect, test, type APIRequestContext } from "@playwright/test";
import { LEGACY_URLS } from "../src/features/seo/legacyRedirects";
import { DEMO } from "./helpers";

// Referencement : redirections des anciennes URL WordPress, sitemap, robots.txt
// et balises d'une page d'article. Tout passe par `request`, sans suivre les
// redirections : on verifie le premier saut, pas la page d'arrivee.

/** Brouillon seme par `app:e2e:seed-blog` (jamais publie). */
const DRAFT_SLUG = "brouillon-de-demonstration";

/** Origine attendue dans robots.txt et le sitemap (`SITE_URL` de la stack e2e). */
const SITE_URL = "http://localhost:3000";

const NO_REDIRECT = { maxRedirects: 0 } as const;

async function expectRedirect(
  request: APIRequestContext,
  source: string,
  destination: string,
): Promise<void> {
  const response = await request.get(source, NO_REDIRECT);
  expect(response.status(), source).toBe(301);
  expect(response.headers()["location"], source).toBe(destination);
}

test.describe("anciennes URL WordPress", () => {
  for (const [source, destination] of LEGACY_URLS) {
    test(`${source} redirige vers ${destination}`, async ({ request }) => {
      await expectRedirect(request, source, destination);
      await expectRedirect(request, `${source}/`, destination);
    });
  }

  test("les motifs génériques redirigent", async ({ request }) => {
    await expectRedirect(request, "/2023/05/06/article-inconnu", "/articles");
    await expectRedirect(request, "/2023/05/", "/articles");
    await expectRedirect(request, "/feed/", "/articles");
    await expectRedirect(request, "/page/2/", "/articles");
    await expectRedirect(request, "/author/x/", "/a-propos");
  });

  test("la chaîne de requête est conservée", async ({ request }) => {
    await expectRedirect(
      request,
      "/2026/04/18/odin/?utm_source=x",
      "/realisations/odin?utm_source=x",
    );
  });

  test("la barre finale est retirée en un seul saut", async ({ request }) => {
    await expectRedirect(request, "/offre/", "/offre");
    await expectRedirect(request, "/contact/", "/contact");

    const contact = await request.get("/contact", NO_REDIRECT);
    expect(contact.status()).toBe(200);
  });

  test("l'administration WordPress répond 404", async ({ request }) => {
    for (const path of ["/wp-login.php", "/wp-admin", "/wp-admin/"]) {
      const response = await request.get(path, NO_REDIRECT);
      expect(response.status(), path).toBe(404);
    }
  });
});

test("le sitemap liste l'article publié, ni le brouillon ni l'admin", async ({
  request,
}) => {
  const response = await request.get("/sitemap.xml", NO_REDIRECT);
  expect(response.status()).toBe(200);
  const xml = await response.text();

  expect(xml).toContain(`<loc>${SITE_URL}/articles/${DEMO.slug}</loc>`);
  expect(xml).not.toContain(DRAFT_SLUG);
  expect(xml).not.toContain("/admin");
});

test("robots.txt interdit l'indexation hors production et cite le sitemap", async ({
  request,
}) => {
  const response = await request.get("/robots.txt", NO_REDIRECT);
  expect(response.status()).toBe(200);
  const text = await response.text();

  // Ligne exacte : `Disallow: /admin` (site indexable) ne doit pas suffire.
  expect(text).toMatch(/^Disallow: \/$/m);
  expect(text).toContain(`Sitemap: ${SITE_URL}/sitemap.xml`);
});

/** Valeur d'un attribut de la premiere balise `<tag>` qui porte `match`. */
function attribute(
  html: string,
  tag: string,
  match: string,
  name: string,
): string | undefined {
  for (const [element] of html.matchAll(new RegExp(`<${tag}\\b[^>]*>`, "g"))) {
    if (element.includes(match)) {
      return new RegExp(`\\b${name}="([^"]*)"`).exec(element)?.[1];
    }
  }
  return undefined;
}

type JsonLdNode = { "@type"?: string } & Record<string, unknown>;

/** Noeuds JSON-LD de la page (un objet, un tableau ou un `@graph`). */
function jsonLdNodes(html: string): JsonLdNode[] {
  const scripts = html.matchAll(
    /<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g,
  );
  return [...scripts].flatMap(([, json]): JsonLdNode[] => {
    const data = JSON.parse(json ?? "null") as
      JsonLdNode | JsonLdNode[] | { "@graph": JsonLdNode[] };
    if (Array.isArray(data)) {
      return data;
    }
    if ("@graph" in data && Array.isArray(data["@graph"])) {
      return data["@graph"] as JsonLdNode[];
    }
    return [data as JsonLdNode];
  });
}

test("une page d'article porte son JSON-LD, sa canonique, noindex et son image de partage", async ({
  request,
}) => {
  const response = await request.get(`/articles/${DEMO.slug}`, NO_REDIRECT);
  expect(response.status()).toBe(200);
  const html = await response.text();

  const posting = jsonLdNodes(html).find((n) => n["@type"] === "BlogPosting");
  expect(posting, "JSON-LD BlogPosting").toBeDefined();
  expect(posting?.["headline"]).toBe(DEMO.title);
  expect(posting?.["datePublished"]).toEqual(expect.any(String));
  expect((posting?.["author"] as { name?: string } | undefined)?.name).toBe(
    "Jean Marius",
  );

  expect(attribute(html, "link", 'rel="canonical"', "href")).toBe(
    `${SITE_URL}/articles/${DEMO.slug}`,
  );
  expect(attribute(html, "meta", 'name="robots"', "content")).toBe(
    "noindex, nofollow",
  );

  // Next 16 suffixe l'URL de l'image : on suit celle de la balise. Elle est
  // absolue (SITE_URL) ; on garde le chemin pour viser la stack testee.
  const ogImage = attribute(html, "meta", 'property="og:image"', "content");
  expect(ogImage, "og:image").toBeDefined();
  const imageUrl = new URL(ogImage ?? "", SITE_URL);
  const image = await request.get(
    `${imageUrl.pathname}${imageUrl.search}`,
    NO_REDIRECT,
  );
  expect(image.status()).toBe(200);
  expect(image.headers()["content-type"]).toBe("image/png");
  expect((await image.body()).subarray(1, 4).toString("ascii")).toBe("PNG");
});
