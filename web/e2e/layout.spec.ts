import type { Page, TestInfo } from "@playwright/test";
import { expect, test } from "./fixtures";
import {
  editPage,
  HOME,
  openPageEditor,
  readPage,
  SEEDED_CASE_STUDY,
} from "./content";
import {
  API_URL,
  apiToken,
  api,
  DEMO,
  expectNoHorizontalScroll,
  login,
  png,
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

// Theme sombre unique : le meme fond quel que soit le reglage du systeme.
const BACKGROUND = "rgb(13, 21, 38)"; // --bg #0D1526

for (const colorScheme of ["light", "dark"] as const) {
  test.describe(`public template, system ${colorScheme}`, () => {
    test.use({ colorScheme });

    for (const path of [
      "/",
      "/articles",
      "/offre",
      "/a-propos",
      "/realisations",
      `/realisations/${SEEDED_CASE_STUDY.slug}`,
      "/contact",
      "/mentions-legales",
    ]) {
      test(`on ${path}: dark background, no horizontal scroll, 44 px targets`, async ({
        page,
      }, testInfo) => {
        await smallestScreen(page, testInfo);
        await page.goto(path);
        await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
        await expect(page.locator("html")).toHaveCSS(
          "background-color",
          BACKGROUND,
        );
        await page.evaluate(() => document.fonts.ready);
        await expectTouchTargets(page);
        await expectNoHorizontalScroll(page);
      });
    }

    // L'admin garde ses couleurs claires d'origine dans les deux themes
    // (globals.css) : on verifie qu'il reste lisible et sans defilement.
    test("on /admin/pages/accueil: no horizontal scroll", async ({
      page,
    }, testInfo) => {
      await smallestScreen(page, testInfo);
      await login(page, "owner");
      await openPageEditor(page, "accueil");
      await expect(
        page.getByRole("heading", { level: 1, name: "Accueil" }),
      ).toBeVisible();
      await expectNoHorizontalScroll(page);
    });

    test("seeded home: contact button visible without scrolling at 390 x 664", async ({
      page,
    }) => {
      await page.setViewportSize({ width: 390, height: 664 });
      await page.goto("/");
      await expect(
        page.getByRole("heading", { level: 1, name: HOME.heroTitle }),
      ).toBeVisible();
      await page.evaluate(() => document.fonts.ready);
      const contact = page.getByRole("link", { name: HOME.contact });
      expect(await page.evaluate(() => window.scrollY)).toBe(0);
      const box = await contact.boundingBox();
      expect(box, "bouton « Parlons de votre équipe »").not.toBeNull();
      expect(
        (box?.y ?? Infinity) + (box?.height ?? 0),
        "bas du bouton, en px depuis le haut de la page",
      ).toBeLessThanOrEqual(664);
      await expect(contact).toBeInViewport({ ratio: 1 });
    });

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

// Le filet de l'en-tete suffit : une premiere section (ici le texte libre seme
// en tete de /realisations, apres le h1 masque) ne trace pas un second filet.
test("first section under the header draws no second rule", async ({
  page,
}) => {
  await page.goto("/realisations");
  await expect(page.getByRole("heading", { level: 1 })).toBeAttached();
  const first = page.locator("main#contenu > section").first();
  await expect(first).toHaveCSS("border-top-width", "0px");
  // Les sections suivantes gardent leur filet.
  await expect(page.locator("main#contenu > section").nth(1)).toHaveCSS(
    "border-top-width",
    "1px",
  );
});

const SITE_OWNER = "Jean Marius";

// Signature de l'accroche (portrait, nom, bio, disponibilite) : la bio seme
// reste courte, ne repete pas le nom, et son lien garde une cible de 44 px.
test("hero signature: short bio without the name, 44 px bio link", async ({
  page,
  request,
  content,
}, testInfo) => {
  await smallestScreen(page, testInfo);
  const owner = await apiToken(request, "owner");
  const upload = await request.post(`${API_URL}/api/admin/media`, {
    headers: { Authorization: `Bearer ${owner}` },
    multipart: {
      file: { name: "portrait.png", mimeType: "image/png", buffer: png(48) },
    },
  });
  expect(upload.ok(), await upload.text()).toBe(true);
  const media = (await upload.json()) as { id: string };

  await content.keepPage("accueil");
  const home = await readPage(request, owner, "accueil");
  const [hero, ...rest] = home.content.blocks;
  expect(hero?.type).toBe("hero");
  const bio = String(hero?.bio);
  expect(bio.length).toBeLessThanOrEqual(60);
  expect(bio).not.toContain(SITE_OWNER);
  await editPage(request, "accueil", {
    blocks: [
      {
        ...hero!,
        portrait: { mediaId: media.id, alt: "Portrait de démonstration" },
        bio: `${bio} · [À propos](/a-propos)`,
      },
      ...rest,
    ],
  });

  await page.goto("/");
  const signature = page.locator("section").first();
  await expect(signature.getByText(SITE_OWNER)).toHaveCount(1);
  const link = signature.getByRole("link", { name: "À propos" });
  await expect(link).toBeVisible();
  const box = await link.boundingBox();
  expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
  expect(box?.width ?? 0).toBeGreaterThanOrEqual(44);
  await expectTouchTargets(page);
  await expectNoHorizontalScroll(page);
});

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
