import type { Page, TestInfo } from "@playwright/test";
import { expect, test } from "./fixtures";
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

/** Chaque lien et bouton visible mesure au moins 44 x 44 px. */
async function expectTouchTargets(page: Page): Promise<void> {
  const small = await page.evaluate(() =>
    Array.from(document.querySelectorAll<HTMLElement>("a, button"))
      .filter((el) => el.checkVisibility() && !el.matches(".skip-link"))
      .map((el) => {
        const { width, height } = el.getBoundingClientRect();
        return { text: el.textContent?.trim(), width, height };
      })
      .filter(({ width, height }) => width < 44 || height < 44),
  );
  expect(small, "cibles tactiles de moins de 44 px").toEqual([]);
}

/** Mobile : la plus petite largeur visee (360 px). */
async function smallestScreen(page: Page, testInfo: TestInfo): Promise<void> {
  if (testInfo.project.name === "mobile") {
    await page.setViewportSize({ width: 360, height: 800 });
  }
}

const BACKGROUNDS = {
  light: "rgb(246, 247, 251)", // --bg #F6F7FB
  dark: "rgb(11, 18, 32)", // --bg #0B1220
} as const;

for (const colorScheme of ["light", "dark"] as const) {
  test.describe(`public template, ${colorScheme} theme`, () => {
    test.use({ colorScheme });

    for (const path of ["/", "/articles"]) {
      test(`on ${path}: theme, no horizontal scroll, 44 px targets`, async ({
        page,
      }, testInfo) => {
        await smallestScreen(page, testInfo);
        await page.goto(path);
        await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
        await expect(page.locator("html")).toHaveCSS(
          "background-color",
          BACKGROUNDS[colorScheme],
        );
        await page.evaluate(() => document.fonts.ready);
        await expectTouchTargets(page);
        await expectNoHorizontalScroll(page);
      });
    }

    test("skip link is focusable and leads to #contenu", async ({
      page,
    }, testInfo) => {
      await smallestScreen(page, testInfo);
      await page.goto("/");
      await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
      await page.keyboard.press("Tab");
      const skip = page.getByRole("link", { name: "Aller au contenu" });
      await expect(skip).toBeFocused();
      await expect(skip).toBeInViewport();
      const box = await skip.boundingBox();
      expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
      await page.keyboard.press("Enter");
      await expect(page).toHaveURL(/#contenu$/);
      await expect(page.locator("main#contenu")).toHaveCount(1);
    });

    test("mobile menu opens, closes on Escape, links 44 px", async ({
      page,
    }, testInfo) => {
      test.skip(testInfo.project.name !== "mobile", "menu des petits ecrans");
      await smallestScreen(page, testInfo);
      await page.goto("/articles");
      // Le libelle passe de « Menu » a « Fermer » : on suit le bouton par
      // ce qu'il controle.
      const button = page.locator('button[aria-controls="menu-mobile"]');
      await expect(button).toHaveText("Menu");
      // Hydratation : le clic n'a d'effet qu'une fois le composant interactif.
      await expect(async () => {
        await button.click();
        await expect(button).toHaveAttribute("aria-expanded", "true", {
          timeout: 500,
        });
      }).toPass();
      await expect(button).toHaveText("Fermer");
      const menu = page.locator("#menu-mobile");
      await expect(menu.getByRole("link")).toHaveCount(4);
      const current = menu.getByRole("link", { name: "Articles" });
      await expect(current).toHaveAttribute("aria-current", "page");
      // Page courante : un repere hors couleur (WCAG 1.4.1), absent ailleurs.
      await expect(current).toHaveCSS("text-decoration-line", "underline");
      await expect(menu.getByRole("link", { name: "Offre" })).toHaveCSS(
        "text-decoration-line",
        "none",
      );
      await expectTouchTargets(page);
      await expectNoHorizontalScroll(page);

      await page.keyboard.press("Escape");
      await expect(button).toHaveAttribute("aria-expanded", "false");
      await expect(button).toHaveText("Menu");
      await expect(button).toBeFocused();
      await expect(menu).toBeHidden();
    });
  });
}

test("admin pages render without the public header", async ({ page }) => {
  await page.goto("/admin/login");
  await expect(
    page.getByRole("button", { name: "Se connecter" }),
  ).toBeEnabled();
  await expect(page.locator(".site-header")).toHaveCount(0);
  await expect(page.locator("[data-status]")).toHaveCount(0);
  await expect(page.locator("main#contenu")).toHaveCount(1);
});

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
    createdArticles,
  }, testInfo) => {
    // Une ligne sans espace (URL longue) : le cas qui deborde le plus souvent.
    const id = unique(testInfo);
    const longLine = `https://example.com/${"segment-sans-espace-".repeat(8)}`;
    const article = await publishedArticle(request, {
      title: `Mise en page ${id}`,
      slug: `mise-en-page-${id}`,
      body: `Premier paragraphe.\n\n${longLine}`,
    });
    createdArticles.track(article.id);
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
