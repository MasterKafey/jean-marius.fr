// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { requireSession } from "@/features/auth/requireSession";
import { listAdminCategories } from "@/features/articles/adminReads";
import CategoriesPage from "./page";

vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/articles/adminReads", () => ({
  listAdminCategories: vi.fn(),
}));
vi.mock("@/features/categories/CategoryManager", () => ({
  CategoryManager: (props: {
    role: string;
    categories: { name: string }[];
  }) => (
    <div data-testid="manager">
      {`${props.role} ${props.categories.map((c) => c.name).join(",")}`}
    </div>
  ),
}));

beforeEach(() => {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role: "agent",
    email: "x@example.test",
  });
  vi.mocked(listAdminCategories).mockResolvedValue([
    { id: "1", name: "Missions", slug: "missions", articleCount: 0 },
  ]);
});
afterEach(cleanup);

describe("CategoriesPage", () => {
  it("requires a session and hands the categories and the role to the manager", async () => {
    render(await CategoriesPage());

    expect(requireSession).toHaveBeenCalledWith("/admin/categories");
    expect(listAdminCategories).toHaveBeenCalledWith("tok");
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Catégories",
    );
    expect(screen.getByTestId("manager")).toHaveTextContent("agent Missions");
  });

  it("shows an alert with Recharger instead of the list when the API fails", async () => {
    vi.mocked(listAdminCategories).mockResolvedValue(null);
    render(await CategoriesPage());

    const alert = screen.getByRole("alert");
    expect(alert).toHaveTextContent(
      "Impossible de lire les catégories, réessayez.",
    );
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", "/admin/categories");
    expect(screen.queryByTestId("manager")).toBeNull();
  });
});
