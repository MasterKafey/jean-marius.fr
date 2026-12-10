import { expect, test } from "@playwright/test";
import {
  apiToken,
  api,
  DEMO,
  expectNoHorizontalScroll,
  login,
  publishedArticle,
  unique,
  waitForArticleForm,
} from "./helpers";

// Pas de `networkidle` : chaque page est attendue sur un repere visible (titre)
// et, pour les formulaires d'administration, sur leur marqueur d'hydratation.
// Chaque page est mesuree a deux largeurs, avec connexion : delai elargi.
test.describe.configure({ timeout: 60_000 });

test.describe("no horizontal scroll", () => {
  test("on /", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
    await expectNoHorizontalScroll(page);
  });

  test("on /admin/login", async ({ page }) => {
    await page.goto("/admin/login");
    await expect(
      page.getByRole("button", { name: "Se connecter" }),
    ).toBeEnabled();
    await expectNoHorizontalScroll(page);
  });

  test("on /admin/disponibilite", async ({ page }) => {
    await login(page, "owner");
    await page.goto("/admin/disponibilite");
    await expect(page.locator("form[data-hydrated]")).toBeAttached();
    await expectNoHorizontalScroll(page);
  });

  test("on /articles", async ({ page }) => {
    await page.goto("/articles");
    await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
    await expectNoHorizontalScroll(page);
  });

  test("on an article", async ({ page }) => {
    await page.goto(`/articles/${DEMO.slug}`);
    await expect(
      page.getByRole("heading", { level: 1, name: DEMO.title }),
    ).toBeVisible();
    await expectNoHorizontalScroll(page);
  });

  test("on /admin/articles", async ({ page }) => {
    await login(page, "owner");
    await page.goto("/admin/articles");
    await expect(
      page.getByRole("link", { name: DEMO.title }).first(),
    ).toBeVisible();
    await expectNoHorizontalScroll(page);
  });

  test("on the new article form", async ({ page }) => {
    await login(page, "owner");
    await page.goto("/admin/articles/nouveau");
    await waitForArticleForm(page);
    await expectNoHorizontalScroll(page);
  });

  test("on the edit and revision pages, with a long unbroken line", async ({
    page,
    request,
  }, testInfo) => {
    // Une ligne sans espace (URL longue) : le cas qui deborde le plus souvent.
    const id = unique(testInfo);
    const longLine = `https://example.com/${"segment-sans-espace-".repeat(8)}`;
    const article = await publishedArticle(request, {
      title: `Mise en page ${id}`,
      slug: `mise-en-page-${id}`,
      body: `Premier paragraphe.\n\n${longLine}`,
    });
    const agent = await apiToken(request, "agent");
    await api(request, agent, "PUT", `/api/admin/articles/${article.id}`, {
      version: article.version,
      changes: { body: `Paragraphe modifié.\n\n${longLine}/fin` },
    });

    await login(page, "owner");
    await page.goto(`/admin/articles/${article.id}`);
    await waitForArticleForm(page);
    await expectNoHorizontalScroll(page);

    await page.goto(`/admin/articles/${article.id}/revision`);
    await expect(
      page.getByRole("heading", { level: 1, name: "Révision en attente" }),
    ).toBeVisible();
    await expectNoHorizontalScroll(page);
  });
});
