import { expect, test } from "./fixtures";
import {
  AFTER_ACTION,
  api,
  apiToken,
  articleFormStatus,
  createArticle,
  lifecycleForm,
  login,
  publishedArticle,
  setAgentCanPublish,
  switchTo,
  unique,
  waitForArticleForm,
  type ArticleView,
} from "./helpers";

test("agent edit of a published article becomes a revision and the public page is unchanged until owner approves", async ({
  page,
  request,
  createdArticles,
}, testInfo) => {
  const id = unique(testInfo);
  const article = await publishedArticle(request, {
    title: `Révision ${id}`,
    slug: `revision-${id}`,
    body: `Texte en ligne ${id}.`,
  });
  createdArticles.track(article.id);
  const publicUrl = `/articles/${article.content.slug}`;

  await login(page, "agent");
  await page.goto(`/admin/articles/${article.id}`);
  await waitForArticleForm(page);
  await page.getByLabel("Contenu (Markdown)").fill(`Texte proposé ${id}.`);
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();
  await expect(articleFormStatus(page)).toHaveText(
    "Modification enregistrée comme révision : Jean doit la valider.",
    AFTER_ACTION,
  );

  // L'article en ligne ne change pas tant que Jean n'a pas valide.
  await page.goto(publicUrl);
  await expect(page.getByText(`Texte en ligne ${id}.`)).toBeVisible();
  await expect(page.getByText(`Texte proposé ${id}.`)).toHaveCount(0);

  await switchTo(page, "owner");
  await page.goto("/admin/articles");
  await page
    .getByRole("link", { name: `Révision en attente : Révision ${id}` })
    .click();
  await expect(page).toHaveURL(
    new RegExp(`/admin/articles/${article.id}/revision$`),
  );
  await expect(
    page.getByRole("heading", { level: 1, name: "Révision en attente" }),
  ).toBeVisible();
  await expect(page.getByText("Proposée par l'agent")).toBeVisible();
  // Diff du corps, ligne par ligne : ancienne ligne retiree, nouvelle ajoutee.
  await expect(
    page.locator("del", { hasText: `Texte en ligne ${id}.` }),
  ).toBeVisible();
  await expect(
    page.locator("ins", { hasText: `Texte proposé ${id}.` }),
  ).toBeVisible();

  await page.getByRole("button", { name: "Valider la révision" }).click();
  await expect(page).toHaveURL(
    new RegExp(`/admin/articles/${article.id}$`),
    AFTER_ACTION,
  );
  await expect(articleFormStatus(page)).toHaveText(
    "Révision validée.",
    AFTER_ACTION,
  );

  // Le message ne revient pas au rechargement.
  await page.reload();
  await waitForArticleForm(page);
  await expect(articleFormStatus(page)).toBeEmpty();

  await page.goto(publicUrl);
  await expect(page.getByText(`Texte proposé ${id}.`)).toBeVisible();
  await expect(page.getByText(`Texte en ligne ${id}.`)).toHaveCount(0);
});

test.describe("agent publishing setting", () => {
  // Le reglage est global : on le remet a son etat par defaut quoi qu'il arrive.
  test.afterEach(async ({ request }) => {
    await setAgentCanPublish(request, false);
  });

  test("agent cannot publish until owner enables the setting", async ({
    page,
    request,
    createdArticles,
  }, testInfo) => {
    await setAgentCanPublish(request, false);
    const id = unique(testInfo);
    const agent = await apiToken(request, "agent");
    const draft = await createArticle(request, agent, {
      title: `Publication agent ${id}`,
      slug: `publication-agent-${id}`,
      body: `Écrit par l'agent ${id}.`,
    });
    createdArticles.track(draft.id);
    const editUrl = `/admin/articles/${draft.id}`;

    await login(page, "agent");
    await page.goto(editUrl);
    await waitForArticleForm(page);
    const lifecycle = lifecycleForm(page);
    await expect(
      lifecycle.getByRole("button", { name: "Envoyer en relecture" }),
    ).toBeEnabled();
    await expect(
      lifecycle.getByRole("button", { name: "Publier" }),
    ).toHaveCount(0);

    await switchTo(page, "owner");
    await page.goto("/admin/reglages");
    // Le bouton n'est actif qu'une fois le formulaire hydrate.
    await expect(
      page.getByRole("button", { name: "Enregistrer" }),
    ).toBeEnabled();
    await page.getByLabel("L'agent peut publier directement").check();
    await page.getByRole("button", { name: "Enregistrer" }).click();
    await expect(page.getByRole("status")).toHaveText(
      "Réglage enregistré.",
      AFTER_ACTION,
    );

    await switchTo(page, "agent");
    await page.goto(editUrl);
    await waitForArticleForm(page);
    await lifecycle.getByLabel("Date de publication").fill("2026-12-01T10:00");
    await lifecycle.getByRole("button", { name: "Publier" }).click();
    await expect(lifecycle.getByRole("status")).toHaveText(
      "Article publié.",
      AFTER_ACTION,
    );

    await page.goto(`/articles/publication-agent-${id}`);
    await expect(
      page.getByRole("heading", { level: 1, name: `Publication agent ${id}` }),
    ).toBeVisible();
  });
});

test("stale edit shows the reload message", async ({
  browser,
  page,
  request,
  createdArticles,
}, testInfo) => {
  const id = unique(testInfo);
  const owner = await apiToken(request, "owner");
  const draft = await createArticle(request, owner, {
    title: `Concurrence ${id}`,
    slug: `concurrence-${id}`,
    body: "Brouillon.",
  });
  createdArticles.track(draft.id);
  const editUrl = `/admin/articles/${draft.id}`;

  // Deux contextes de navigateur, chacun avec sa propre session, ouvrent la
  // meme version. Le second reprend l'appareil emule du projet.
  const {
    baseURL,
    viewport,
    userAgent,
    deviceScaleFactor,
    isMobile,
    hasTouch,
  } = testInfo.project.use;
  const otherContext = await browser.newContext({
    baseURL,
    viewport,
    userAgent,
    deviceScaleFactor,
    isMobile,
    hasTouch,
  });
  try {
    const second = await otherContext.newPage();
    await login(page, "owner");
    await login(second, "owner");
    await page.goto(editUrl);
    await second.goto(editUrl);
    await waitForArticleForm(page);
    await waitForArticleForm(second);

    await page
      .getByLabel("Titre", { exact: true })
      .fill(`Premier onglet ${id}`);
    await page
      .getByRole("button", { name: "Enregistrer", exact: true })
      .click();
    await expect(articleFormStatus(page)).toHaveText(
      "Article enregistré.",
      AFTER_ACTION,
    );

    await second
      .getByLabel("Titre", { exact: true })
      .fill(`Second onglet ${id}`);
    await second
      .getByRole("button", { name: "Enregistrer", exact: true })
      .click();
    const alert = second.locator("form[data-hydrated]").getByRole("alert");
    await expect(alert.locator("p")).toHaveText(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
      AFTER_ACTION,
    );
    await expect(alert.getByRole("link", { name: "Recharger" })).toBeVisible();

    // Rien n'a ete ecrase : l'API garde le titre du premier onglet.
    const current = await api<ArticleView>(
      request,
      owner,
      "GET",
      `/api/admin/articles/${draft.id}`,
    );
    expect(current.content.title).toBe(`Premier onglet ${id}`);

    await alert.getByRole("link", { name: "Recharger" }).click();
    await waitForArticleForm(second);
    await expect(second.getByLabel("Titre", { exact: true })).toHaveValue(
      `Premier onglet ${id}`,
    );
  } finally {
    await otherContext.close();
  }
});
