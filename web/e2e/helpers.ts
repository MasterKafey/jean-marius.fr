import { expect, type Page } from "@playwright/test";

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
  await expect(page).toHaveURL(/\/admin(\/|$)/);
  await expect(page).not.toHaveURL(/\/admin\/login/);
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
