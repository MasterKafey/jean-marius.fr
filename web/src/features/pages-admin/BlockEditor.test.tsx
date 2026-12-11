// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  within,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { savePage } from "./actions";
import { BlockEditor } from "./BlockEditor";
import { BLOCK_TYPES } from "./blockLabels";
import { newBlock } from "./blockFormData";
import {
  CONFLICT_MESSAGE,
  INITIAL_PAGE_FORM_STATE,
  REVISION_SAVED_MESSAGE,
  type PageFormState,
} from "./messages";
import type { Block, PageContent } from "./types";

vi.mock("./actions", () => ({ savePage: vi.fn() }));
vi.mock("@/features/articles/actions", () => ({ uploadCover: vi.fn() }));

const A = "0190a0b4-2f1e-7c3a-9b1d-00000000000a";
const B = "0190a0b4-2f1e-7c3a-9b1d-00000000000b";
const STUDY = "0190a0b4-2f1e-7c3a-9b1d-0000000000ca";

const content: PageContent = {
  seoTitle: null,
  description: "Offre",
  blocks: [
    {
      id: A,
      type: "steps",
      title: "Méthode",
      numbered: true,
      items: [{ label: null, title: "Cadrer", text: "On pose le cadre." }],
    },
    {
      id: B,
      type: "faq",
      title: "Questions",
      items: [{ question: "Quand ?", answer: "Bientôt." }],
    },
  ],
};

function resolveWith(state: Partial<PageFormState>) {
  vi.mocked(savePage).mockResolvedValue({
    ...INITIAL_PAGE_FORM_STATE,
    ...state,
  });
}

function editor(overrides: Partial<Parameters<typeof BlockEditor>[0]> = {}) {
  return (
    <BlockEditor
      pageKey="offre"
      version={4}
      content={content}
      role="owner"
      caseStudies={[{ id: STUDY, label: "ArchiLAN (Publié)" }]}
      {...overrides}
    />
  );
}

function sentData(): FormData {
  return vi.mocked(savePage).mock.calls[0]?.[1] as FormData;
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("BlockEditor", () => {
  it("shows one collapsible block per entry, numbered, with its anchor and buttons", () => {
    const { container } = render(editor());

    const details = container.querySelectorAll("details");
    expect(details).toHaveLength(2);
    expect(details[0]?.querySelector("summary")).toHaveTextContent(
      "1. Étapes — Méthode",
    );
    expect(details[1]?.querySelector("summary")).toHaveTextContent(
      "2. Questions fréquentes — Questions",
    );
    const first = within(details[0] as HTMLElement);
    expect(first.getByText(`Ancre : #${A}`)).toBeInTheDocument();
    expect(first.getByRole("button", { name: "Monter" })).toBeDisabled();
    expect(first.getByRole("button", { name: "Descendre" })).toBeEnabled();
    expect(
      first.getByRole("button", { name: "Supprimer le bloc" }),
    ).toBeEnabled();
    // Elements numerotes, puis un groupe vide pour en ajouter un.
    expect(first.getByRole("group", { name: "Étape 1" })).toBeInTheDocument();
    expect(
      first.getByRole("group", { name: "Nouvelle étape" }),
    ).toBeInTheDocument();
  });

  it("offers the SEO fields, the block type list and Ajouter un bloc", () => {
    render(editor());
    expect(
      screen.getByLabelText("Titre de référencement (optionnel)"),
    ).toHaveValue("");
    expect(screen.getByLabelText("Description")).toHaveValue("Offre");
    const select = screen.getByLabelText("Type de bloc");
    expect(
      within(select)
        .getAllByRole("option")
        .map((option) => option.textContent),
    ).toContain("Questions fréquentes");
    expect(
      screen.getByRole("button", { name: "Ajouter un bloc" }),
    ).toBeInTheDocument();
  });

  it("disables every button before hydration", () => {
    const html = renderToString(editor());
    const buttons = html.match(/<button[^>]*>/g) ?? [];
    expect(buttons.length).toBeGreaterThan(4);
    expect(buttons.every((button) => button.includes('disabled=""'))).toBe(
      true,
    );
  });

  it("each button posts the whole form with its intent and the rendered version", async () => {
    render(editor());

    fireEvent.click(screen.getAllByRole("button", { name: "Monter" })[1]!);

    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    const data = sentData();
    expect(data.get("intent")).toBe("up:1");
    expect(data.get("key")).toBe("offre");
    expect(data.get("version")).toBe("4");
    expect(data.get("blocks.0.id")).toBe(A);
    expect(data.get("blocks.1.items.0.question")).toBe("Quand ?");
  });

  it("Ajouter un bloc sends the chosen type", async () => {
    render(editor());
    fireEvent.change(screen.getByLabelText("Type de bloc"), {
      target: { value: "cta" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Ajouter un bloc" }));

    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(sentData().get("intent")).toBe("add");
    expect(sentData().get("newBlockType")).toBe("cta");
  });

  it("revision_saved outcome shows the revision message", async () => {
    resolveWith({
      message: REVISION_SAVED_MESSAGE,
      snapshot: { version: 5, content, saved: true },
      nonce: "n1",
    });
    render(editor({ role: "agent" }));

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    await vi.waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        REVISION_SAVED_MESSAGE,
      ),
    );
  });

  it("409 shows reload message", async () => {
    resolveWith({ formError: CONFLICT_MESSAGE, conflict: true });
    render(editor());

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent(CONFLICT_MESSAGE);
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", "/admin/pages/offre");
    expect(savePage).toHaveBeenCalledTimes(1);
  });

  it("shows a block violation under its field, opens the block and focuses the field", async () => {
    const draft: PageContent = {
      ...content,
      blocks: [content.blocks[1]!, content.blocks[0]!],
    };
    resolveWith({
      formError: "Corrigez les champs signalés.",
      blockErrors: { [A]: { "items.0.title": "Ce champ est obligatoire." } },
      snapshot: { version: 4, content: draft, saved: false },
      nonce: "n2",
    });
    const { container } = render(editor());

    fireEvent.click(screen.getAllByRole("button", { name: "Monter" })[1]!);

    // Le premier « Titre de l'étape » : celui de l'étape 1 (le second est vide, à ajouter).
    await screen.findByRole("alert");
    const [field] = screen.getAllByRole("textbox", {
      name: "Titre de l'étape",
    });
    if (!field) throw new Error("no field");
    expect(field).toHaveAttribute("aria-invalid", "true");
    expect(field).toHaveAccessibleDescription(
      expect.stringContaining("Ce champ est obligatoire."),
    );
    expect(field.closest("details")).toHaveAttribute("open");
    // Le contenu envoye (bloc deplace) reste affiche.
    expect(container.querySelector("details summary")).toHaveTextContent(
      "1. Questions fréquentes",
    );
    await vi.waitFor(() => expect(document.activeElement).toBe(field));
  });

  it("after Monter, focus follows the moved block", async () => {
    const moved: PageContent = {
      ...content,
      blocks: [content.blocks[1]!, content.blocks[0]!],
    };
    resolveWith({
      message: "Page enregistrée.",
      snapshot: { version: 5, content: moved, saved: true },
      nonce: "n3",
    });
    const { container } = render(editor());

    fireEvent.click(screen.getAllByRole("button", { name: "Monter" })[1]!);

    await vi.waitFor(() =>
      expect(document.activeElement).toBe(
        container.querySelector("details summary"),
      ),
    );
    expect(document.activeElement).toHaveTextContent("1. Questions fréquentes");
  });

  it("an error outside any field focuses the alert", async () => {
    resolveWith({ formError: "30 éléments maximum." });
    render(editor());
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    const alert = await screen.findByRole("alert");
    await vi.waitFor(() => expect(document.activeElement).toBe(alert));
  });

  it("tells the agent that saving makes a revision; Jean may propose one", () => {
    render(editor({ role: "agent" }));
    expect(
      screen.getByText(/deviennent une révision : Jean doit la valider/),
    ).toBeInTheDocument();
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
    cleanup();
    render(editor());
    expect(screen.getByLabelText("Proposer comme révision")).not.toBeChecked();
  });

  it("every field has a visible label", () => {
    const blocks: Block[] = BLOCK_TYPES.map((type, index) =>
      newBlock(
        type,
        `0190a0b4-2f1e-7c3a-9b1d-${String(index).padStart(12, "0")}`,
      ),
    );
    const { container } = render(editor({ content: { ...content, blocks } }));

    const fields = container.querySelectorAll<HTMLElement>(
      "input:not([type=hidden]), select, textarea",
    );
    expect(fields.length).toBeGreaterThan(40);
    const ids = new Set<string>();
    for (const field of fields) {
      expect(field.id, field.outerHTML).not.toBe("");
      expect(ids.has(field.id), `duplicate id ${field.id}`).toBe(false);
      ids.add(field.id);
      const label = container.querySelector(`label[for="${field.id}"]`);
      expect(label, `no label for ${field.id}`).not.toBeNull();
      expect(label?.textContent?.trim(), field.id).not.toBe("");
      expect(label?.className ?? "").not.toMatch(/srOnly/);
    }
  });
});
