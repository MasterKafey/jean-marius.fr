import { expect, test } from "./fixtures";
import {
  createCaseStudy,
  editPage,
  highlightBlock,
  publishFromAdmin,
  readPage,
  type CaseStudyView,
} from "./content";
import {
  AFTER_ACTION,
  API_URL,
  api,
  apiToken,
  login,
  setAgentCanPublish,
  switchTo,
  unique,
} from "./helpers";

test.describe("case studies", () => {
  // Le reglage est global : etat par defaut (desactive) avant et apres.
  test.beforeEach(async ({ request }) => {
    await setAgentCanPublish(request, false);
  });
  test.afterEach(async ({ request }) => {
    await setAgentCanPublish(request, false);
  });

  test("agent publishes nothing: case study stays out of /realisations until owner publishes", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const title = `Étude ${id}`;
    const slug = `etude-${id}`;

    await login(page, "agent");
    await page.goto("/admin/realisations/nouveau");
    await expect(page.locator("form[data-hydrated]")).toBeAttached();
    await page.getByLabel("Titre", { exact: true }).fill(title);
    await page.getByLabel("Slug").fill(slug);
    await page.getByLabel("Description").fill(`Description ${id}.`);
    await page.getByLabel("Résumé").fill(`Résumé ${id}.`);
    await page.getByLabel("Contenu (Markdown)").fill(`Contenu ${id}.`);
    const save = page.getByRole("button", { name: "Enregistrer", exact: true });
    await expect(save).toBeEnabled();
    await save.click();
    await expect(page).toHaveURL(
      /\/admin\/realisations\/[0-9a-f-]{36}(\?|$)/,
      AFTER_ACTION,
    );
    const caseStudyId = /realisations\/([0-9a-f-]{36})/.exec(page.url())?.[1];
    expect(caseStudyId).toBeDefined();
    content.trackCaseStudy(caseStudyId as string);

    // L'agent ne peut que l'envoyer en relecture.
    const lifecycle = page.getByRole("form", { name: "Cycle de vie" });
    await expect(
      lifecycle.getByRole("button", { name: "Envoyer en relecture" }),
    ).toBeEnabled();
    await expect(
      lifecycle.getByRole("button", { name: "Publier" }),
    ).toHaveCount(0);
    await lifecycle
      .getByRole("button", { name: "Envoyer en relecture" })
      .click();
    await expect(lifecycle.getByRole("status")).toHaveText(
      "Étude de cas envoyée en relecture.",
      AFTER_ACTION,
    );
    await expect(
      lifecycle.getByRole("button", { name: "Publier" }),
    ).toHaveCount(0);
    // Et l'API le lui refuse aussi.
    const agent = await apiToken(request, "agent");
    const current = await api<CaseStudyView>(
      request,
      agent,
      "GET",
      `/api/admin/case-studies/${caseStudyId}`,
    );
    const refused = await request.post(
      `${API_URL}/api/admin/case-studies/${caseStudyId}/publish`,
      {
        headers: { Authorization: `Bearer ${agent}` },
        data: {
          version: current.version,
          publishedAt: "2026-12-01T10:00:00+01:00",
        },
      },
    );
    expect(refused.status()).toBe(403);

    await page.goto("/realisations");
    await expect(
      page.getByRole("heading", { level: 1, name: "Réalisations" }),
    ).toBeAttached();
    await expect(page.getByText(title)).toHaveCount(0);
    expect((await request.get(`/realisations/${slug}`)).status()).toBe(404);

    await switchTo(page, "owner");
    await page.goto(`/admin/realisations/${caseStudyId}`);
    await expect(page.locator("form[data-hydrated]").first()).toBeAttached();
    await publishFromAdmin(page);

    await page.goto("/realisations");
    await page.getByRole("link", { name: title }).click();
    await expect(page).toHaveURL(new RegExp(`/realisations/${slug}$`));
    await expect(
      page.getByRole("heading", { level: 1, name: title }),
    ).toBeVisible();
  });

  test("case study appears in the home highlight once published", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const owner = await apiToken(request, "owner");
    const caseStudy = await createCaseStudy(request, owner, {
      title: `Mise en avant ${id}`,
      slug: `mise-en-avant-${id}`,
    });
    content.trackCaseStudy(caseStudy.id);
    await content.keepPage("accueil");
    const heading = `Preuve ${id}`;
    const home = await readPage(request, owner, "accueil");
    await editPage(request, "accueil", {
      blocks: [...home.content.blocks, highlightBlock(caseStudy.id, heading)],
    });

    // Brouillon : la mise en avant est omise, le reste de l'accueil s'affiche.
    await page.goto("/");
    await expect(
      page.getByRole("heading", { level: 1, name: /ingénierie assistée/ }),
    ).toBeVisible();
    await expect(page.getByRole("heading", { name: heading })).toHaveCount(0);

    await login(page, "owner");
    await page.goto(`/admin/realisations/${caseStudy.id}`);
    await expect(page.locator("form[data-hydrated]").first()).toBeAttached();
    await publishFromAdmin(page);

    await page.goto("/");
    const section = page.locator("section", {
      has: page.getByRole("heading", { level: 2, name: heading }),
    });
    await expect(section).toBeVisible();
    await expect(
      section.getByRole("link", { name: "Lire l'étude de cas" }),
    ).toHaveAttribute("href", `/realisations/${caseStudy.content.slug}`);
  });
});
