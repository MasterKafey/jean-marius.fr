import type { Page } from "@playwright/test";
import { expect, test } from "./fixtures";
import { HOME } from "./content";
import {
  AFTER_ACTION,
  API_URL,
  apiToken,
  login,
  switchTo,
  unique,
} from "./helpers";

/** Ligne de l'avis dans /admin/avis, par son auteur (unique par test). */
async function reviewRow(page: Page, author: string) {
  await page.goto("/admin/avis");
  const row = page.getByRole("row").filter({ hasText: author });
  await expect(row).toHaveCount(1);
  return row;
}

test("owner selects a review and it appears on / immediately; agent cannot select", async ({
  page,
  request,
  content,
}, testInfo) => {
  const id = unique(testInfo);
  const text = `Un avis vérifiable ${id}.`;
  const author = `Auteur ${id}`;
  const url = `https://www.linkedin.com/in/demo-${id}/details/recommendations/`;

  // L'agent prepare l'avis.
  await login(page, "agent");
  await page.goto("/admin/avis/nouveau");
  await expect(page.locator("form[data-hydrated]")).toBeAttached();
  await page.getByLabel("Texte").fill(text);
  await page.getByLabel("Auteur", { exact: true }).fill(author);
  await page.getByLabel("Source").selectOption({ label: "LinkedIn" });
  // Un lien court ne mene pas a l'avis : refuse.
  await page.getByLabel("Lien vers l'avis (https)").fill("https://lnkd.in/e2e");
  const save = page.getByRole("button", { name: "Enregistrer", exact: true });
  await expect(save).toBeEnabled();
  await save.click();
  await expect(
    page.getByText("Le lien doit mener à l'avis sur LinkedIn."),
  ).toBeVisible(AFTER_ACTION);
  await page.getByLabel("Lien vers l'avis (https)").fill(url);
  await save.click();
  await expect(page).toHaveURL(
    /\/admin\/avis\/[0-9a-f-]{36}(\?|$)/,
    AFTER_ACTION,
  );
  const reviewId = /avis\/([0-9a-f-]{36})/.exec(page.url())?.[1];
  expect(reviewId).toBeDefined();
  content.trackReview(reviewId as string);

  // L'agent ne peut pas l'afficher : ni bouton, ni API.
  let row = await reviewRow(page, author);
  await expect(row.getByText("Masqué")).toBeVisible();
  await expect(
    row.getByRole("button", { name: "Afficher sur le site" }),
  ).toHaveCount(0);
  const agent = await apiToken(request, "agent");
  const refused = await request.post(
    `${API_URL}/api/admin/reviews/${reviewId}/select`,
    { headers: { Authorization: `Bearer ${agent}` }, data: { version: 1 } },
  );
  expect(refused.status()).toBe(403);
  await page.goto("/");
  await expect(
    page.getByRole("heading", { level: 2, name: HOME.reviews }),
  ).toBeVisible();
  await expect(page.getByText(text)).toHaveCount(0);

  // Jean l'affiche : en ligne tout de suite, sans revision.
  await switchTo(page, "owner");
  row = await reviewRow(page, author);
  await row.getByRole("button", { name: "Afficher sur le site" }).click();
  await expect(row.getByRole("status")).toHaveText(
    "Avis affiché sur le site.",
    AFTER_ACTION,
  );
  await page.goto("/");
  const review = page.locator("figure", { hasText: text });
  await expect(review).toBeVisible();
  await expect(review.getByRole("link", { name: "LinkedIn" })).toHaveAttribute(
    "href",
    url,
  );

  // L'agent peut le retirer.
  await switchTo(page, "agent");
  row = await reviewRow(page, author);
  await row.getByRole("button", { name: "Retirer du site" }).click();
  await expect(row.getByRole("status")).toHaveText(
    "Avis retiré du site.",
    AFTER_ACTION,
  );
  await page.goto("/");
  await expect(page.getByText(text)).toHaveCount(0);
});
