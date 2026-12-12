// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createCategory, deleteCategory, renameCategory } from "./actions";
import { CategoryManager } from "./CategoryManager";
import type { CategoryResult } from "./messages";

vi.mock("./actions", () => ({
  createCategory: vi.fn(),
  renameCategory: vi.fn(),
  deleteCategory: vi.fn(),
}));

const MISSIONS = "0190a0b4-2f1e-7c3a-9b1d-000000000001";
const ARCHI = "0190a0b4-2f1e-7c3a-9b1d-000000000002";

const categories = [
  { id: MISSIONS, name: "Missions", slug: "missions", articleCount: 3 },
  { id: ARCHI, name: "Architecture", slug: "architecture", articleCount: 1 },
];

function result(overrides: Partial<CategoryResult>): CategoryResult {
  return {
    ok: false,
    message: null,
    fieldError: null,
    formError: null,
    ...overrides,
  };
}

function sent(mock: typeof createCategory): FormData {
  return vi.mocked(mock).mock.calls[0]?.[0] as FormData;
}

beforeEach(() => {
  vi.mocked(createCategory).mockResolvedValue(
    result({ ok: true, message: "Catégorie créée." }),
  );
  vi.mocked(renameCategory).mockResolvedValue(
    result({ ok: true, message: "Catégorie renommée." }),
  );
  vi.mocked(deleteCategory).mockResolvedValue(
    result({ ok: true, message: "Catégorie supprimée." }),
  );
});
afterEach(cleanup);

describe("CategoryManager", () => {
  it("lists name, slug and article count", () => {
    render(<CategoryManager categories={categories} role="owner" />);

    const list = screen.getByRole("list", { name: "Toutes les catégories" });
    const items = within(list).getAllByRole("listitem");
    expect(items).toHaveLength(2);
    expect(items[0]).toHaveTextContent("Missions");
    expect(items[0]).toHaveTextContent("missions");
    expect(items[0]).toHaveTextContent("3 articles");
    expect(items[1]).toHaveTextContent("1 article");
  });

  it("says when there is no category", () => {
    render(<CategoryManager categories={[]} role="owner" />);
    expect(screen.getByText("Aucune catégorie.")).toBeInTheDocument();
  });

  it("buttons are disabled before hydration", () => {
    const html = renderToString(
      <CategoryManager categories={categories} role="owner" />,
    );
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Créer la catégorie/);
  });

  it("creates a category and confirms politely, then empties the field", async () => {
    render(<CategoryManager categories={categories} role="agent" />);

    const input = screen.getByLabelText("Nom");
    fireEvent.change(input, { target: { value: "Conseil" } });
    fireEvent.click(screen.getByRole("button", { name: "Créer la catégorie" }));

    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent("Catégorie créée."),
    );
    expect(sent(createCategory).get("name")).toBe("Conseil");
    expect(screen.getByRole("status")).toHaveAttribute("aria-live", "polite");
    expect(input).toHaveValue("");
  });

  it("maps a name error under the field", async () => {
    vi.mocked(createCategory).mockResolvedValue(
      result({ fieldError: "Cette catégorie existe déjà." }),
    );
    render(<CategoryManager categories={categories} role="owner" />);

    fireEvent.change(screen.getByLabelText("Nom"), {
      target: { value: "Missions" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Créer la catégorie" }));

    const error = await screen.findByText("Cette catégorie existe déjà.");
    const input = screen.getByLabelText("Nom");
    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input.getAttribute("aria-describedby")).toContain(error.id);
    expect(input).toHaveValue("Missions");
  });

  it("agent sees create only, no rename or delete", () => {
    render(<CategoryManager categories={categories} role="agent" />);

    expect(
      screen.getByRole("button", { name: "Créer la catégorie" }),
    ).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Renommer/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /Supprimer/ })).toBeNull();
  });

  it("gives every row button a unique accessible name with the category", () => {
    render(<CategoryManager categories={categories} role="owner" />);

    const names = screen
      .getAllByRole("button")
      .map((button) => button.getAttribute("aria-label") ?? button.textContent);
    expect(names).toEqual([
      "Créer la catégorie",
      "Renommer Missions",
      "Supprimer Missions",
      "Renommer Architecture",
      "Supprimer Architecture",
    ]);
    expect(new Set(names).size).toBe(names.length);
  });

  it("renames inline, with the current name, then confirms", async () => {
    render(<CategoryManager categories={categories} role="owner" />);

    fireEvent.click(screen.getByRole("button", { name: "Renommer Missions" }));
    const input = screen.getByLabelText("Nouveau nom de Missions");
    expect(input).toHaveValue("Missions");
    expect(input).toHaveFocus();
    fireEvent.change(input, { target: { value: "Mission" } });
    fireEvent.click(
      screen.getByRole("button", { name: "Enregistrer le nom de Missions" }),
    );

    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Catégorie renommée.",
      ),
    );
    expect(sent(renameCategory).get("id")).toBe(MISSIONS);
    expect(sent(renameCategory).get("name")).toBe("Mission");
    expect(screen.queryByLabelText("Nouveau nom de Missions")).toBeNull();
  });

  it("keeps the rename form open with the error under its field", async () => {
    vi.mocked(renameCategory).mockResolvedValue(
      result({ fieldError: "60 caractères maximum." }),
    );
    render(<CategoryManager categories={categories} role="owner" />);

    fireEvent.click(screen.getByRole("button", { name: "Renommer Missions" }));
    fireEvent.click(
      screen.getByRole("button", { name: "Enregistrer le nom de Missions" }),
    );

    await screen.findByText("60 caractères maximum.");
    expect(screen.getByLabelText("Nouveau nom de Missions")).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    // Le champ de creation n'est pas concerne.
    expect(screen.getByLabelText("Nom")).not.toHaveAttribute("aria-invalid");
  });

  it("cancels a rename without calling the API", () => {
    render(<CategoryManager categories={categories} role="owner" />);
    fireEvent.click(screen.getByRole("button", { name: "Renommer Missions" }));
    fireEvent.click(
      screen.getByRole("button", { name: "Annuler le renommage de Missions" }),
    );
    expect(screen.queryByLabelText("Nouveau nom de Missions")).toBeNull();
    expect(renameCategory).not.toHaveBeenCalled();
  });

  it("deletes in two steps inside the page, never with window.confirm", async () => {
    const confirmSpy = vi.spyOn(window, "confirm");
    render(<CategoryManager categories={categories} role="owner" />);

    fireEvent.click(screen.getByRole("button", { name: "Supprimer Missions" }));
    expect(deleteCategory).not.toHaveBeenCalled();
    const confirm = screen.getByRole("button", {
      name: "Confirmer la suppression de Missions",
    });
    expect(confirm).toHaveFocus();
    fireEvent.click(confirm);

    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Catégorie supprimée.",
      ),
    );
    expect(sent(deleteCategory).get("id")).toBe(MISSIONS);
    expect(confirmSpy).not.toHaveBeenCalled();
  });

  it("delete category shows API message", async () => {
    vi.mocked(deleteCategory).mockResolvedValue(
      result({ formError: "Cette catégorie contient des articles." }),
    );
    render(<CategoryManager categories={categories} role="owner" />);

    fireEvent.click(screen.getByRole("button", { name: "Supprimer Missions" }));
    fireEvent.click(
      screen.getByRole("button", {
        name: "Confirmer la suppression de Missions",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Cette catégorie contient des articles.",
    );
    expect(screen.getByRole("status")).toHaveTextContent("");
  });

  it("cancels a deletion", () => {
    render(<CategoryManager categories={categories} role="owner" />);
    fireEvent.click(screen.getByRole("button", { name: "Supprimer Missions" }));
    fireEvent.click(
      screen.getByRole("button", {
        name: "Annuler la suppression de Missions",
      }),
    );
    expect(
      screen.getByRole("button", { name: "Supprimer Missions" }),
    ).toBeInTheDocument();
    expect(deleteCategory).not.toHaveBeenCalled();
  });
});
