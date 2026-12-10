import { expect, test } from "@playwright/test";
import { ACCOUNTS, login, openAvailabilityForm } from "./helpers";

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

  await page.goto("/");
  await expect(page.getByText("En mission").first()).toBeVisible();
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

  await page.goto("/");
  await expect(page.getByText("En mission")).toHaveCount(0);
  await expect(
    page.getByText("Disponible", { exact: true }).first(),
  ).toBeVisible();
});

test("past date shows validation error", async ({ page }) => {
  // Horloge de l'API en APP_ENV=test : MockClock figee au 2026-12-10, donc
  // 2020-01-01 est sans ambiguite dans le passe.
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
