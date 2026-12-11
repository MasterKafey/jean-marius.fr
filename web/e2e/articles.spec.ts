import { expect, test } from "./fixtures";
import {
  AFTER_ACTION,
  articleFormStatus,
  DEMO,
  inOneYear,
  lifecycleForm,
  login,
  png,
  unique,
  waitForArticleForm,
} from "./helpers";

const EDIT_URL = /\/admin\/articles\/([0-9a-f-]{36})(\?.*)?$/;

/** Identifiant de l'article dont la page d'edition est ouverte. */
function articleIdOf(url: string): string {
  const match = EDIT_URL.exec(new URL(url).pathname);
  if (match?.[1] === undefined) {
    throw new Error(`Pas une page d'édition d'article : ${url}`);
  }
  return match[1];
}

test("owner writes, schedules then publishes an article and it appears on /articles", async ({
  page,
  createdArticles,
}, testInfo) => {
  const id = unique(testInfo);
  const title = `Article e2e ${id}`;
  const slug = `article-e2e-${id}`;

  await login(page, "owner");
  await page.goto("/admin/articles/nouveau");
  await waitForArticleForm(page);

  await page.getByLabel("Titre", { exact: true }).fill(title);
  await page.getByLabel("Slug").fill(slug);
  await page
    .getByLabel("Description")
    .fill("Un article écrit de bout en bout.");
  await page.getByLabel("Catégorie").selectOption({ label: DEMO.category });
  await page.getByLabel("Image de couverture").setInputFiles({
    name: "couverture.png",
    mimeType: "image/png",
    buffer: png(),
  });
  await expect(
    page.getByAltText("Aperçu de l'image de couverture"),
  ).toBeVisible(AFTER_ACTION);
  await page.getByLabel("Texte alternatif").fill("Un carré gris");
  await page
    .getByLabel("Contenu (Markdown)")
    .fill(`## Introduction\n\nCorps de l'article ${id}.`);
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();

  await expect(page).toHaveURL(EDIT_URL, AFTER_ACTION);
  createdArticles.track(articleIdOf(page.url()));
  await expect(articleFormStatus(page)).toHaveText(
    "Article enregistré.",
    AFTER_ACTION,
  );
  await expect(
    page.getByRole("heading", { level: 1, name: title }),
  ).toBeVisible();
  const editUrl = page.url();

  // Programme : date future, relative a l'heure reelle (celle de l'API e2e).
  const lifecycle = lifecycleForm(page);
  await lifecycle.getByLabel("Date de publication").fill(inOneYear());
  await lifecycle.getByRole("button", { name: "Publier" }).click();
  await expect(lifecycle.getByRole("status")).toHaveText(
    "Article programmé.",
    AFTER_ACTION,
  );
  await expect(page.getByText("Programmé", { exact: true })).toBeVisible();

  await page.goto("/articles");
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
  await expect(page.getByRole("link", { name: title })).toHaveCount(0);

  // Publie maintenant : depublier, puis publier sans date.
  await page.goto(editUrl);
  await waitForArticleForm(page);
  await lifecycle.getByRole("button", { name: "Dépublier" }).click();
  await expect(lifecycle.getByRole("status")).toHaveText(
    "Article dépublié.",
    AFTER_ACTION,
  );
  await lifecycle.getByLabel("Date de publication").fill("");
  await lifecycle.getByRole("button", { name: "Publier" }).click();
  await expect(lifecycle.getByRole("status")).toHaveText(
    "Article publié.",
    AFTER_ACTION,
  );

  await page.goto("/articles");
  await page.getByRole("link", { name: title }).click();
  await expect(page).toHaveURL(new RegExp(`/articles/${slug}$`));
  await expect(
    page.getByRole("heading", { level: 1, name: title }),
  ).toBeVisible();
  await expect(page.getByText(`Corps de l'article ${id}.`)).toBeVisible();
  const cover = page.getByRole("img", { name: "Un carré gris" });
  await expect(cover).toBeVisible();
  // L'image est reellement servie (relais /media), pas seulement inseree.
  await expect
    .poll(() => cover.evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBeGreaterThan(0);
});

test("flash message does not reappear after a reload", async ({
  page,
  createdArticles,
}, testInfo) => {
  await login(page, "owner");
  await page.goto("/admin/articles/nouveau");
  await waitForArticleForm(page);
  await page
    .getByLabel("Titre", { exact: true })
    .fill(`Brouillon ${unique(testInfo)}`);
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();

  await expect(articleFormStatus(page)).toHaveText(
    "Article enregistré.",
    AFTER_ACTION,
  );
  createdArticles.track(articleIdOf(page.url()));
  // Le drapeau `?cree=1` est retire de l'URL une fois le message affiche.
  await expect(page).toHaveURL(/\/admin\/articles\/[0-9a-f-]{36}$/);

  await page.reload();
  await waitForArticleForm(page);
  await expect(articleFormStatus(page)).toBeEmpty();
});

test("former slug redirects to the new one", async ({ page, request }) => {
  const response = await request.get(`/articles/${DEMO.formerSlug}`, {
    maxRedirects: 0,
  });
  expect(response.status()).toBe(308);
  expect(response.headers()["location"]).toBe(`/articles/${DEMO.slug}`);

  await page.goto(`/articles/${DEMO.formerSlug}`);
  await expect(page).toHaveURL(new RegExp(`/articles/${DEMO.slug}$`));
  await expect(
    page.getByRole("heading", { level: 1, name: DEMO.title }),
  ).toBeVisible();
});
