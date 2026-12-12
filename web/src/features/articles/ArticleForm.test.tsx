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
import { ArticleForm, type ArticleFormProps } from "./ArticleForm";
import { saveArticle } from "./actions";
import {
  CONFLICT_MESSAGE,
  FORBIDDEN_MESSAGE,
  INITIAL_FORM_STATE,
  type ArticleFormState,
} from "./messages";

vi.mock("./actions", () => ({
  saveArticle: vi.fn(),
  renderPreview: vi.fn(),
  uploadCover: vi.fn(),
}));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";

const props: ArticleFormProps = {
  article: { id: ID, version: 3, status: "draft" },
  role: "owner",
  categories: [
    { id: "c1", name: "Architecture" },
    { id: "c2", name: "Agents" },
  ],
  initial: {
    title: "Titre",
    seoTitle: "",
    slug: "titre",
    description: "",
    categoryId: "c2",
    coverMediaId: "",
    coverUrl: "",
    coverAlt: "",
    body: "Bonjour",
  },
};

function renderForm(overrides: Partial<ArticleFormProps> = {}) {
  return render(<ArticleForm {...props} {...overrides} />);
}

function resolveWith(state: Partial<ArticleFormState>) {
  vi.mocked(saveArticle).mockResolvedValue({ ...INITIAL_FORM_STATE, ...state });
}

function save() {
  fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("ArticleForm", () => {
  it("labels every field with the exact texts", () => {
    renderForm();
    for (const label of [
      "Titre",
      "Titre de référencement (optionnel)",
      "Slug",
      "Description",
      "Catégorie",
      "Image de couverture",
      "Texte alternatif",
      "Contenu (Markdown)",
    ]) {
      expect(screen.getByLabelText(label)).toBeInTheDocument();
    }
    expect(screen.getByRole("tab", { name: "Aperçu" })).toBeInTheDocument();
  });

  it("fills the category select from the categories", () => {
    renderForm();
    const select = screen.getByLabelText("Catégorie");
    expect(
      within(select)
        .getAllByRole("option")
        .map((o) => o.textContent),
    ).toEqual(["Choisir une catégorie", "Architecture", "Agents"]);
    expect(select).toHaveValue("c2");
  });

  it("carries the rendered version and id in hidden fields", () => {
    renderForm();
    const form = document.querySelector("form");
    expect(form).toHaveAttribute("method", "post");
    expect(form?.querySelector('input[name="version"]')).toHaveValue("3");
    expect(form?.querySelector('input[name="id"]')).toHaveValue(ID);
  });

  it("follows the new version once the page re-renders", () => {
    const { rerender } = renderForm();
    rerender(
      <ArticleForm {...props} article={{ ...props.article!, version: 4 }} />,
    );
    expect(document.querySelector('input[name="version"]')).toHaveValue("4");
  });

  it("owner sees Proposer comme révision", () => {
    renderForm({ article: { id: ID, version: 3, status: "published" } });
    expect(
      screen.getByRole("checkbox", { name: "Proposer comme révision" }),
    ).not.toBeChecked();
  });

  it("hides Proposer comme révision from Jean while a revision is pending", () => {
    renderForm({
      article: { id: ID, version: 3, status: "published" },
      pendingRevision: true,
    });
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
    expect(
      screen.getByText(
        "Une révision est en attente : approuvez-la ou refusez-la avant d'en proposer une autre.",
      ),
    ).toBeVisible();
  });

  it("hides Proposer comme révision from the agent and outside Published", () => {
    renderForm({
      role: "agent",
      article: { id: ID, version: 3, status: "published" },
    });
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
    cleanup();
    renderForm({ article: { id: ID, version: 3, status: "draft" } });
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
  });

  it("shows live counters linked to their fields, without live announcements", () => {
    renderForm();
    const title = screen.getByLabelText("Titre");
    expect(screen.getByText("5/120")).toBeInTheDocument();
    expect(screen.getByText("0/70")).toBeInTheDocument();
    expect(screen.getByText("0/160")).toBeInTheDocument();

    fireEvent.change(title, { target: { value: "a".repeat(121) } });

    const counter = screen.getByText("121/120");
    expect(title.getAttribute("aria-describedby")).toContain(counter.id);
    expect(counter).not.toHaveAttribute("aria-live");
    expect(counter).toHaveAttribute("data-state", "error");
    expect(title).toHaveAttribute("aria-invalid", "true");
  });

  it("submit button disabled before hydration", () => {
    const html = renderToString(<ArticleForm {...props} />);
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Enregistrer<\/button>/);
  });

  it("enables the button once mounted", () => {
    renderForm();
    expect(screen.getByRole("button", { name: "Enregistrer" })).toBeEnabled();
  });

  it("revision_saved outcome shows the revision message", async () => {
    resolveWith({
      message:
        "Modification enregistrée comme révision : Jean doit la valider.",
    });
    renderForm({ role: "agent" });

    save();

    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Modification enregistrée comme révision : Jean doit la valider.",
      ),
    );
  });

  it("shows a message given by the page (after a creation)", () => {
    renderForm({ initialMessage: "Article enregistré." });
    expect(screen.getByRole("status")).toHaveTextContent("Article enregistré.");
  });

  it("fills the flash after mount so it is announced: the server HTML has an empty status", () => {
    const html = renderToString(
      <ArticleForm {...props} initialMessage="Révision validée." />,
    );
    expect(html).toMatch(/<p role="status"[^>]*><\/p>/);
    expect(html).not.toContain("Révision validée.");

    renderForm({ initialMessage: "Révision validée." });
    expect(screen.getByRole("status")).toHaveTextContent("Révision validée.");
  });

  it("409 shows the reload message", async () => {
    resolveWith({ conflict: true, formError: CONFLICT_MESSAGE });
    renderForm();

    save();

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", `/admin/articles/${ID}`);
  });

  it("403 shows the owner-only message", async () => {
    resolveWith({ formError: FORBIDDEN_MESSAGE });
    renderForm();

    save();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
  });

  it("puts a 422 violation under its field", async () => {
    resolveWith({ errors: { slug: "Ce slug est déjà utilisé." } });
    renderForm();

    save();

    const message = await screen.findByText("Ce slug est déjà utilisé.");
    const slug = screen.getByLabelText("Slug");
    expect(slug).toHaveAttribute("aria-invalid", "true");
    expect(slug.getAttribute("aria-describedby")).toContain(message.id);
  });

  it("keeps the typed values after an error", async () => {
    resolveWith({ errors: { title: "Le titre est obligatoire." } });
    renderForm();
    fireEvent.change(screen.getByLabelText("Description"), {
      target: { value: "Gardée" },
    });

    save();

    await screen.findByText("Le titre est obligatoire.");
    expect(screen.getByLabelText("Description")).toHaveValue("Gardée");
  });
});
