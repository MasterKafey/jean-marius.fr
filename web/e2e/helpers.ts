import { crc32, deflateSync } from "node:zlib";
import {
  expect,
  type APIRequestContext,
  type Page,
  type TestInfo,
} from "@playwright/test";

// Comptes jetables semes par `app:e2e:seed` (APP_ENV=test uniquement).
export const PASSWORD = "e2e-password-0123456789";
export const ACCOUNTS = {
  owner: { email: "owner@e2e.test", label: "Jean" },
  agent: { email: "agent@e2e.test", label: "Agent" },
} as const;

export type Role = keyof typeof ACCOUNTS;

/** Connecte le role donne et attend la page d'administration. */
export async function login(page: Page, role: Role): Promise<void> {
  await page.goto("/admin/login");
  await page.getByLabel("E-mail").fill(ACCOUNTS[role].email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/admin(\/|$)/, AFTER_ACTION);
  await expect(page).not.toHaveURL(/\/admin\/login/, AFTER_ACTION);
}

/**
 * Delai des attentes qui suivent une action serveur (enregistrement, cycle de
 * vie, validation) : elle traverse Next, l'API et la base, puis la page est
 * relue. Les autres attentes gardent le delai par defaut (5 s).
 */
export const AFTER_ACTION = { timeout: 15_000 };

/** Change de compte dans le meme onglet : la session tient dans un cookie. */
export async function switchTo(page: Page, role: Role): Promise<void> {
  await page.context().clearCookies();
  await login(page, role);
}

/**
 * Le formulaire de disponibilite n'a pas d'`action` native : avant
 * l'hydratation, un envoi retombe sur un GET natif. Il pose `data-hydrated`
 * une fois interactif ; on l'attend avant d'agir.
 */
export async function openAvailabilityForm(page: Page): Promise<void> {
  await page.goto("/admin/disponibilite");
  await expect(page.locator("form[data-hydrated]")).toBeAttached();
  await expect(page.getByRole("button", { name: "Enregistrer" })).toBeEnabled();
}

/**
 * Formulaire d'article interactif : `data-hydrated` pose, et « Enregistrer »
 * actif (il ne l'est qu'apres l'hydratation).
 */
export async function waitForArticleForm(page: Page): Promise<void> {
  await expect(page.locator("form[data-hydrated]")).toBeAttached();
  await expect(
    page.getByRole("button", { name: "Enregistrer", exact: true }),
  ).toBeEnabled();
}

/** Formulaire du cycle de vie (Publier, Dépublier…) de la page d'edition. */
export function lifecycleForm(page: Page) {
  return page.getByRole("form", { name: "Cycle de vie" });
}

/** Region `role="status"` du formulaire d'article (et non celle du cycle de vie). */
export function articleFormStatus(page: Page) {
  return page.locator("form[data-hydrated]").getByRole("status");
}

// --- API : mise en place des donnees de chaque test -------------------------
//
// Les tests preparent leurs articles par l'API reelle (port 8080 de la stack
// e2e), puis verifient l'interface. Chaque test cree ses propres articles avec
// un slug unique : ni dependance a l'ordre d'execution, ni collision entre
// projets, reprises ou executions successives sur la meme base.

export const API_URL = process.env.E2E_API_URL ?? "http://localhost:8080";

/** Categorie et article de demonstration semes par `app:e2e:seed-blog`. */
export const DEMO = {
  category: "Architecture",
  categorySlug: "architecture",
  slug: "article-de-demonstration",
  formerSlug: "ancien-article-de-demonstration",
  title: "Article de démonstration",
} as const;

/**
 * Instant passe quel que soit le jour du passage (l'API e2e suit l'horloge
 * reelle) : les articles publies ainsi n'ecartent pas, en tete de /articles,
 * ceux publies « maintenant » par les tests qui les y cherchent.
 */
export const PAST = "2026-12-01T10:00:00+01:00";

/**
 * Valeur de champ datetime-local a un an d'ici : futur pour l'API (horloge
 * reelle) quel que soit le jour du passage et le fuseau du navigateur.
 */
export function inOneYear(): string {
  const date = new Date(Date.now() + 365 * 24 * 60 * 60 * 1000);
  return date.toISOString().slice(0, 16);
}

function pngChunk(type: string, data: Buffer): Buffer {
  const length = Buffer.alloc(4);
  length.writeUInt32BE(data.length);
  const body = Buffer.concat([Buffer.from(type, "ascii"), data]);
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(body));
  return Buffer.concat([length, body, crc]);
}

/** PNG valide de `size` x `size` pixels, d'une couleur unie. */
export function png(size = 8): Buffer {
  const header = Buffer.alloc(13);
  header.writeUInt32BE(size, 0);
  header.writeUInt32BE(size, 4);
  header[8] = 8; // 8 bits par canal
  header[9] = 2; // RGB
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(size * 3, 0x3c)]);
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    pngChunk("IHDR", header),
    pngChunk("IDAT", deflateSync(Buffer.concat(Array(size).fill(row)))),
    pngChunk("IEND", Buffer.alloc(0)),
  ]);
}

export type ArticleView = {
  id: string;
  version: number;
  status: string;
  content: { title: string; slug: string; body: string };
};

/** Suffixe unique : projet, horodatage et alea. */
export function unique(testInfo: TestInfo): string {
  return [
    testInfo.project.name,
    Date.now().toString(36),
    Math.random().toString(36).slice(2, 8),
  ].join("-");
}

/** Jeton de session d'un compte e2e (meme connexion que l'interface). */
export async function apiToken(
  request: APIRequestContext,
  role: Role,
): Promise<string> {
  const response = await request.post(`${API_URL}/api/auth/login`, {
    data: { email: ACCOUNTS[role].email, password: PASSWORD },
  });
  expect(response.status()).toBe(200);
  return ((await response.json()) as { token: string }).token;
}

export async function api<T>(
  request: APIRequestContext,
  token: string,
  method: "GET" | "POST" | "PUT",
  path: string,
  data?: unknown,
): Promise<T> {
  const response = await request.fetch(`${API_URL}${path}`, {
    method,
    headers: { Authorization: `Bearer ${token}` },
    data,
  });
  expect(
    response.ok(),
    `${method} ${path} : ${response.status()} ${await response.text()}`,
  ).toBe(true);
  return (await response.json()) as T;
}

async function demoCategoryId(
  request: APIRequestContext,
  token: string,
): Promise<string> {
  const categories = await api<{ id: string; slug: string }[]>(
    request,
    token,
    "GET",
    "/api/admin/categories",
  );
  const category = categories.find((c) => c.slug === DEMO.categorySlug);
  if (category === undefined) {
    throw new Error("Catégorie absente : app:e2e:seed-blog a-t-il tourné ?");
  }
  return category.id;
}

/** Brouillon complet (pret a publier), au nom du compte du jeton. */
export async function createArticle(
  request: APIRequestContext,
  token: string,
  fields: { title: string; slug: string; body: string },
): Promise<ArticleView> {
  return api<ArticleView>(request, token, "POST", "/api/admin/articles", {
    ...fields,
    description: `Description de ${fields.title}.`,
    categoryId: await demoCategoryId(request, token),
  });
}

/** Publication antidatee (PAST) : l'article est en ligne tout de suite. */
export async function publishArticle(
  request: APIRequestContext,
  token: string,
  article: ArticleView,
): Promise<ArticleView> {
  return api<ArticleView>(
    request,
    token,
    "POST",
    `/api/admin/articles/${article.id}/publish`,
    { version: article.version, publishedAt: PAST },
  );
}

/** Article publie par Jean, pret pour une revision. */
export async function publishedArticle(
  request: APIRequestContext,
  fields: { title: string; slug: string; body: string },
): Promise<ArticleView> {
  const token = await apiToken(request, "owner");
  return publishArticle(
    request,
    token,
    await createArticle(request, token, fields),
  );
}

/**
 * Retire un article cree par un test (compte de Jean) : depublie s'il est en
 * ligne, puis supprime. Deja supprime : rien a faire.
 */
export async function deleteArticle(
  request: APIRequestContext,
  token: string,
  id: string,
): Promise<void> {
  const path = `/api/admin/articles/${id}`;
  const read = await request.get(`${API_URL}${path}`, {
    headers: { Authorization: `Bearer ${token}` },
  });
  if (read.status() === 404) {
    return;
  }
  expect(read.ok(), `GET ${path} : ${read.status()}`).toBe(true);
  let article = (await read.json()) as ArticleView;
  if (article.status === "published") {
    article = await api<ArticleView>(
      request,
      token,
      "POST",
      `${path}/unpublish`,
      {
        version: article.version,
      },
    );
  }
  const response = await request.delete(`${API_URL}${path}`, {
    headers: { Authorization: `Bearer ${token}` },
    data: { version: article.version },
  });
  expect(response.status(), `DELETE ${path}`).toBe(204);
}

/** Reglage « L'agent peut publier directement » (compte de Jean). */
export async function setAgentCanPublish(
  request: APIRequestContext,
  value: boolean,
): Promise<void> {
  const token = await apiToken(request, "owner");
  await api(request, token, "PUT", "/api/admin/settings", {
    agentCanPublish: value,
  });
}

/**
 * Aucun defilement horizontal, a la largeur du projet puis a 360 px (plus
 * petit ecran vise). Mesure une fois les polices chargees, qui changent les
 * largeurs.
 */
export async function expectNoHorizontalScroll(page: Page): Promise<void> {
  for (const width of [page.viewportSize()?.width, 360]) {
    if (width !== undefined) {
      await page.setViewportSize({ width, height: 800 });
    }
    await page.evaluate(() => document.fonts.ready);
    const { scrollWidth, innerWidth } = await page.evaluate(() => ({
      scrollWidth: document.documentElement.scrollWidth,
      innerWidth: window.innerWidth,
    }));
    expect(scrollWidth, `largeur ${innerWidth}px`).toBeLessThanOrEqual(
      innerWidth,
    );
  }
}
