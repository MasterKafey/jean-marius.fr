import { defineConfig, devices } from "@playwright/test";

// Specs e2e ajoutees aux Tasks 9 a 11. Deux projets : mobile d'abord.
export default defineConfig({
  testDir: "./e2e",
  // La disponibilite est un singleton en base : les deux projets partagent
  // le meme etat, donc execution strictement sequentielle.
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  // Une action serveur traverse toute la stack (Next, API, base) : 5 s par
  // defaut ne suffisent pas toujours sur un poste ou un runner charge.
  expect: { timeout: 10_000 },
  reporter: process.env.CI ? [["list"], ["html", { open: "never" }]] : "list",
  use: {
    baseURL: process.env.E2E_BASE_URL ?? "http://localhost:3000",
    trace: "on-first-retry",
  },
  projects: [
    { name: "mobile", use: { ...devices["Pixel 7"] } },
    {
      name: "desktop",
      use: {
        ...devices["Desktop Chrome"],
        viewport: { width: 1280, height: 800 },
      },
    },
  ],
});
