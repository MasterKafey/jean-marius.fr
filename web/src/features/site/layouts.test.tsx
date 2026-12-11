// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { renderToStaticMarkup } from "react-dom/server";
import { afterEach, describe, expect, it, vi } from "vitest";
import AdminLayout from "@/app/admin/layout";
import ProtectedLayout from "@/app/admin/(protected)/layout";
import RootLayout from "@/app/layout";

vi.mock("next/navigation", () => ({ usePathname: vi.fn(() => "/admin") }));
vi.mock("@/features/site/fonts", () => ({ fontVariables: "fonts" }));
vi.mock("@/features/auth/requireSession", () => ({
  requireSession: vi.fn(async () => ({
    email: "owner@e2e.test",
    role: "owner",
  })),
}));
vi.mock("@/features/auth/actions", () => ({ logout: vi.fn() }));
vi.mock("@/features/availability/AvailabilityBadge", () => ({
  AvailabilityBadge: () => <p data-testid="badge">Disponible</p>,
}));

afterEach(cleanup);

describe("layouts", () => {
  it("admin pages render without the public header", async () => {
    const { container } = render(
      <AdminLayout>
        {await ProtectedLayout({ children: <p>Page</p> })}
      </AdminLayout>,
    );
    expect(container.querySelector(".site-header")).toBeNull();
    expect(container.querySelector("[data-testid=badge]")).toBeNull();
    expect(container.querySelector("main#contenu")).not.toBeNull();
  });

  it("root layout has the skip link and no public header", () => {
    const html = renderToStaticMarkup(
      <RootLayout>
        <main id="contenu" />
      </RootLayout>,
    );
    expect(html).toContain(
      '<a href="#contenu" class="skip-link">Aller au contenu</a>',
    );
    expect(html).toContain('class="fonts"');
    expect(html).not.toContain("site-header");
    expect(html).not.toContain("badge");
  });
});
