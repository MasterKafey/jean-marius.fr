import { expect, test, type Page } from "@playwright/test";
import { HOME } from "./content";
import { ACCOUNTS, login, openAvailabilityForm } from "./helpers";

/**
 * Accueil public : la disponibilite se lit dans l'appel a l'action (dernier
 * bloc seme), plus dans l'en-tete.
 */
async function homeCallToAction(page: Page) {
  await page.goto("/");
  const banner = page.getByRole("banner");
  await expect(banner).toBeVisible();
  await expect(banner.locator("[data-status]")).toHaveCount(0);
  for (const label of ["En mission", "Disponible"]) {
    await expect(banner.getByText(label)).toHaveCount(0);
  }
  return page.locator("section", {
    has: page.getByRole("heading", { level: 2, name: HOME.cta }),
  });
}

// La disponibilite est un singleton partage par les deux projets : chaque test
// pose l'etat qu'il verifie (aucune dependance a l'ordre d'execution).

test("owner sets on mission and public site shows it", async ({ page }) => {
  await login(page, "owner");
  await openAvailabilityForm(page);
  await expect(
    page.getByText(ACCOUNTS.owner.label, { exact: true }),
  ).toBeVisible();

  await page.getByLabel("En mission", { exact: true }).check();
  await page.getByRole("button", { name: "Enregistrer" }).click();
  await expect(page.getByRole("status")).toHaveText(
    "Disponibilité enregistrée.",
  );

  const cta = await homeCallToAction(page);
  await expect(cta.getByText("En mission", { exact: true })).toBeVisible();
});

test("agent can change availability", async ({ page }) => {
  await login(page, "agent");
  await openAvailabilityForm(page);
  await expect(
    page.getByText(ACCOUNTS.agent.label, { exact: true }),
  ).toBeVisible();

  await page.getByLabel("Disponible", { exact: true }).check();
  await page.getByRole("button", { name: "Enregistrer" }).click();
  await expect(page.getByRole("status")).toHaveText(
    "Disponibilité enregistrée.",
  );

  const cta = await homeCallToAction(page);
  await expect(page.getByText("En mission")).toHaveCount(0);
  await expect(cta.getByText("Disponible", { exact: true })).toBeVisible();
});

test("past date shows validation error", async ({ page }) => {
  // L'API e2e suit l'horloge reelle : 2020-01-01 est sans ambiguite dans le
  // passe.
  await login(page, "owner");
  await openAvailabilityForm(page);

  await page.getByLabel("Disponible à partir du").check();
  await page.getByLabel("Date de disponibilité").fill("2020-01-01");
  await page.getByRole("button", { name: "Enregistrer" }).click();

  await expect(
    page.getByText("La date doit être postérieure à aujourd'hui."),
  ).toBeVisible();
  await expect(page.getByRole("status")).toBeEmpty();
});
