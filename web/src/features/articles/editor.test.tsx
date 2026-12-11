// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { PublicationActions } from "./PublicationActions";
import { ArticleForm, type ArticleFormProps } from "./ArticleForm";
import { saveArticle } from "./actions";
import { INITIAL_FORM_STATE, type ArticleFormState } from "./messages";
import { UnsavedChangesProvider } from "./unsavedChanges";

vi.mock("./actions", () => ({
  saveArticle: vi.fn(),
  runLifecycle: vi.fn(),
  renderPreview: vi.fn(),
  uploadCover: vi.fn(),
}));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";

const values = {
  title: "Titre",
  seoTitle: "",
  slug: "titre",
  description: "",
  categoryId: "",
  coverMediaId: "",
  coverUrl: "",
  coverAlt: "",
  body: "Bonjour",
};

const props: ArticleFormProps = {
  article: { id: ID, version: 3, status: "draft" },
  role: "owner",
  categories: [],
  initial: values,
};

function saved(version: number, title: string): ArticleFormState {
  return {
    ...INITIAL_FORM_STATE,
    message: "Article enregistré.",
    article: { version, status: "draft", values: { ...values, title } },
  };
}

function save() {
  fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
}

function sentVersion(call: number): unknown {
  const data = vi.mocked(saveArticle).mock.calls[call]?.[1] as FormData;
  return data.get("version");
}

beforeEach(() => {
  vi.mocked(saveArticle).mockResolvedValue(INITIAL_FORM_STATE);
});
afterEach(cleanup);

describe("article snapshot after a save", () => {
  it("sends the version of the save response, not the stale props", async () => {
    vi.mocked(saveArticle).mockResolvedValueOnce(saved(5, "Titre"));
    render(<ArticleForm {...props} />);

    save();
    await screen.findByText("Article enregistré.");
    save();

    await waitFor(() => expect(saveArticle).toHaveBeenCalledTimes(2));
    expect(sentVersion(0)).toBe("3");
    expect(sentVersion(1)).toBe("5");
  });

  it("takes values and version together from the response", async () => {
    vi.mocked(saveArticle).mockResolvedValueOnce(saved(5, "Titre relu"));
    render(<ArticleForm {...props} />);
    fireEvent.change(screen.getByLabelText("Titre"), {
      target: { value: "Saisie locale" },
    });

    save();

    await waitFor(() =>
      expect(screen.getByLabelText("Titre")).toHaveValue("Titre relu"),
    );
    expect(document.querySelector('input[name="version"]')).toHaveValue("5");
    expect(screen.getByRole("status")).toHaveTextContent("Article enregistré.");
  });

  it("restarts from a newer page read (values and version from the page)", async () => {
    vi.mocked(saveArticle).mockResolvedValueOnce(saved(5, "Réponse"));
    const { rerender } = render(<ArticleForm {...props} />);
    save();
    await screen.findByText("Article enregistré.");

    rerender(
      <ArticleForm
        {...props}
        article={{ id: ID, version: 6, status: "draft" }}
        initial={{ ...values, title: "Lecture v6" }}
      />,
    );

    expect(screen.getByLabelText("Titre")).toHaveValue("Lecture v6");
    expect(document.querySelector('input[name="version"]')).toHaveValue("6");
  });

  it("focuses the first invalid field and sums up in the alert", async () => {
    vi.mocked(saveArticle).mockResolvedValueOnce({
      ...INITIAL_FORM_STATE,
      formError: "Corrigez les champs signalés.",
      errors: { slug: "Ce slug est déjà utilisé.", body: "x" },
    });
    render(<ArticleForm {...props} />);

    save();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Corrigez les champs signalés.",
    );
    expect(screen.getByLabelText("Slug")).toHaveFocus();
  });
});

describe("unsaved changes", () => {
  function renderEditor() {
    render(
      <UnsavedChangesProvider>
        <ArticleForm {...props} />
        <PublicationActions
          resource="articles"
          id={ID}
          version={3}
          status="draft"
          role="owner"
          agentCanPublish={false}
          publishedAt=""
        />
      </UnsavedChangesProvider>,
    );
  }

  it("asks to save before publishing, politely, buttons still enabled", () => {
    renderEditor();
    expect(
      screen.queryByText("Enregistrez vos modifications avant de publier."),
    ).toBeNull();

    fireEvent.change(screen.getByLabelText("Titre"), {
      target: { value: "Changé" },
    });

    const hint = screen.getByText(
      "Enregistrez vos modifications avant de publier.",
    );
    expect(hint).toHaveAttribute("aria-live", "polite");
    expect(screen.getByRole("button", { name: "Publier" })).toBeEnabled();

    fireEvent.change(screen.getByLabelText("Titre"), {
      target: { value: "Titre" },
    });
    expect(
      screen.queryByText("Enregistrez vos modifications avant de publier."),
    ).toBeNull();
  });
});
