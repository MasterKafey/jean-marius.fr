import { expect, test, type Page } from "@playwright/test";
import { login } from "./helpers";

async function expectNoHorizontalScroll(page: Page) {
  await page.waitForLoadState("networkidle");
  const { scrollWidth, innerWidth } = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(scrollWidth).toBeLessThanOrEqual(innerWidth);
}

test.describe("no horizontal scroll", () => {
  test("on /", async ({ page }) => {
    await page.goto("/");
    await expectNoHorizontalScroll(page);
  });

  test("on /admin/login", async ({ page }) => {
    await page.goto("/admin/login");
    await expectNoHorizontalScroll(page);
  });

  test("on /admin/disponibilite", async ({ page }) => {
    await login(page, "owner");
    await page.goto("/admin/disponibilite");
    await expectNoHorizontalScroll(page);
  });
});
