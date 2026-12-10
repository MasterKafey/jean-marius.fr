import { expect, test } from "@playwright/test";
import { ACCOUNTS, login } from "./helpers";

test("redirects to login when not authenticated", async ({ page }) => {
  await page.goto("/admin/disponibilite");

  await expect(page).toHaveURL(/\/admin\/login\?next=/);
  expect(new URL(page.url()).searchParams.get("next")).toBe(
    "/admin/disponibilite",
  );
});

test("wrong password shows error", async ({ page }) => {
  await page.goto("/admin/login");
  await page.waitForLoadState("networkidle");
  await page.getByLabel("E-mail").fill(ACCOUNTS.owner.email);
  await page.getByLabel("Mot de passe").fill("not-the-right-password");
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page.getByText("Identifiants invalides.")).toBeVisible();
  await expect(page).toHaveURL(/\/admin\/login/);
});

test("logout returns to login", async ({ page }) => {
  await login(page, "owner");
  await page.goto("/admin/disponibilite");
  await expect(
    page.getByText(ACCOUNTS.owner.label, { exact: true }),
  ).toBeVisible();

  await page.getByRole("button", { name: "Se déconnecter" }).click();

  await expect(page).toHaveURL(/\/admin\/login/);
  await page.goto("/admin/disponibilite");
  await expect(page).toHaveURL(/\/admin\/login\?next=/);
});
