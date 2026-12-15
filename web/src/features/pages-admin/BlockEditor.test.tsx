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
import { blockFormData, newBlock } from "./blockFormData";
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
    expect(
      first.getByRole("button", { name: "Monter : 1. Étapes — Méthode" }),
    ).toBeDisabled();
    expect(
      first.getByRole("button", { name: "Descendre : 1. Étapes — Méthode" }),
    ).toBeEnabled();
    expect(
      first.getByRole("button", {
        name: "Supprimer le bloc : 1. Étapes — Méthode",
      }),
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

    fireEvent.click(screen.getAllByRole("button", { name: /^Monter : / })[1]!);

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

    fireEvent.click(screen.getAllByRole("button", { name: /^Monter : / })[1]!);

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

    fireEvent.click(screen.getAllByRole("button", { name: /^Monter : / })[1]!);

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

  it("hides « Proposer comme révision » from Jean while a revision is pending", () => {
    render(editor({ pendingRevision: true }));
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
    expect(
      screen.getByText(
        "Une révision est en attente : approuvez-la ou refusez-la avant d'en proposer une autre.",
      ),
    ).toBeVisible();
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

const id = (n: number) =>
  `0190a0b4-2f1e-7c3a-9b1d-${String(n).padStart(12, "0")}`;
const MEDIA = "0190a0b4-2f1e-7c3a-9b1d-0000000000ee";

/** Une page dont chaque type de bloc est rempli, facultatifs compris. */
const full: PageContent = {
  seoTitle: "Offre de Jean",
  description: "Ce que je fais.",
  blocks: [
    {
      id: id(1),
      type: "hero",
      eyebrow: "Architecte",
      title: "Industrialiser le code assisté",
      lead: "Une accroche\nsur deux lignes.",
      primaryCta: { label: "Voir l'offre", href: "/offre" },
      secondaryCta: { label: "Écrire", href: "mailto:jean@example.test" },
      portrait: { mediaId: MEDIA, alt: "Jean" },
      bio: "Première ligne.\n\n- un point\n- un autre",
    },
    {
      id: id(2),
      type: "rich_text",
      title: null,
      body: "# Titre\n\nParagraphe un.\nParagraphe deux.",
    },
    {
      id: id(3),
      type: "steps",
      title: "Méthode",
      numbered: false,
      items: [
        { label: "1", title: "Cadrer", text: "On pose le cadre." },
        { label: "Repère seul", title: "", text: "" },
      ],
    },
    {
      id: id(4),
      type: "case_study_highlight",
      eyebrow: "Preuve",
      caseStudyId: STUDY,
      title: "ArchiLAN",
      intro: "Intro\nen deux lignes.",
      quote: "Une citation.",
      checklist: {
        title: "Ce qui compte",
        items: ["Un", "Deux"],
        footnote: "Note.",
      },
      links: [
        { label: "Voir la preuve", href: "#preuve" },
        { label: "Code", href: "https://github.com/ArchiLAN-dev" },
      ],
    },
    {
      id: id(5),
      type: "checklist",
      title: "Points",
      items: ["A", "B"],
      footnote: "Bas de liste.",
    },
    {
      id: id(6),
      type: "references",
      title: "Missions",
      items: [
        {
          period: "2024",
          title: "Plateforme",
          text: "Texte.",
          caseStudyId: STUDY,
        },
        { period: "2023", title: "", text: "", caseStudyId: null },
      ],
      footnote: "Et d'autres.",
    },
    { id: id(7), type: "reviews", title: "Avis", max: 5 },
    {
      id: id(8),
      type: "faq",
      title: "Questions",
      items: [{ question: "Quand ?", answer: "Bientôt.\n\nVraiment." }],
    },
    {
      id: id(9),
      type: "cta",
      title: "Parlons-en",
      text: "Un texte\nsur deux lignes.",
      button: { label: "Écrire", href: "mailto:jean@example.test" },
      secondary: { label: "L'offre", href: "/offre" },
      showAvailability: true,
    },
  ],
};

describe("BlockEditor round trip", () => {
  it("a submit without edits sends back exactly the rendered page", async () => {
    render(editor({ content: full }));

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(blockFormData(sentData())).toEqual(full);
  });

  it("says the hero bio is shown with the portrait", () => {
    render(editor({ content: full }));
    expect(
      screen.getByLabelText(
        "Bio (Markdown, optionnelle, affichée avec le portrait)",
      ),
    ).toBeInTheDocument();
  });

  it("removing the portrait clears its alt, so the page saves without it", async () => {
    render(editor({ content: full }));
    expect(screen.getByLabelText("Texte alternatif du portrait")).toHaveValue(
      "Jean",
    );

    fireEvent.click(
      screen.getByRole("button", { name: "Retirer le portrait" }),
    );
    expect(screen.getByLabelText("Texte alternatif du portrait")).toHaveValue(
      "",
    );

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(blockFormData(sentData()).blocks[0]).toMatchObject({
      portrait: null,
    });
  });
});

describe("block buttons", () => {
  it("name the block they act on, after their visible text", () => {
    render(editor());
    const [first, second] = screen.getAllByRole("button", {
      name: /^Monter : /,
    });
    expect(first).toHaveAccessibleName("Monter : 1. Étapes — Méthode");
    expect(second).toHaveAccessibleName(
      "Monter : 2. Questions fréquentes — Questions",
    );
    expect(first?.textContent).toMatch(/^Monter/);
  });
});

describe("Supprimer le bloc", () => {
  const remove = () =>
    screen.getByRole("button", {
      name: "Supprimer le bloc : 2. Questions fréquentes — Questions",
    });

  it("asks Jean to confirm before removing a live block", async () => {
    render(editor());

    fireEvent.click(remove());

    expect(savePage).not.toHaveBeenCalled();
    const confirm = screen.getByRole("button", {
      name: "Confirmer la suppression : 2. Questions fréquentes — Questions",
    });
    await vi.waitFor(() => expect(document.activeElement).toBe(confirm));
    expect(
      screen.getByText("Le bloc sera retiré de la page en ligne."),
    ).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: /^Annuler/ }));
    expect(
      screen.queryByRole("button", { name: /^Confirmer la suppression/ }),
    ).toBeNull();
    await vi.waitFor(() => expect(document.activeElement).toBe(remove()));
    expect(savePage).not.toHaveBeenCalled();

    fireEvent.click(remove());
    fireEvent.click(
      screen.getByRole("button", { name: /^Confirmer la suppression/ }),
    );
    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(sentData().get("intent")).toBe("delete:1");
  });

  it("warns that the block buttons save the whole page", () => {
    render(editor());
    expect(
      screen.getByText(
        "Ajouter, monter, descendre ou supprimer un bloc enregistre aussitôt toute la page, avec les modifications en cours.",
      ),
    ).toBeInTheDocument();
  });

  it("removes at once for the agent: the change becomes a revision", async () => {
    render(editor({ role: "agent" }));
    fireEvent.click(remove());
    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(sentData().get("intent")).toBe("delete:1");
  });

  it("removes at once when Jean proposes a revision", async () => {
    render(editor());
    fireEvent.click(screen.getByLabelText("Proposer comme révision"));
    fireEvent.click(remove());
    await vi.waitFor(() => expect(savePage).toHaveBeenCalledTimes(1));
    expect(sentData().get("intent")).toBe("delete:1");
    expect(sentData().get("asRevision")).toBe("on");
  });

  it("offers Chiffres clés with the two empty figures it needs", () => {
    const blocks: Block[] = [newBlock("key_figures", A)];
    render(editor({ content: { ...content, blocks } }));
    const select = screen.getByLabelText("Type de bloc");
    expect(
      within(select)
        .getAllByRole("option")
        .map((option) => option.textContent),
    ).toContain("Chiffres clés");
    expect(
      screen.getAllByRole("group", { name: "Nouveau chiffre" }),
    ).toHaveLength(2);
    for (const value of screen.getAllByLabelText("Valeur")) {
      expect(value).toHaveAttribute("inputmode", "decimal");
    }
  });

  it("offers one more empty figure once the minimum is reached", () => {
    const block = {
      ...newBlock("key_figures", A),
      items: [
        { value: 12, unit: null, label: "Modules", approximate: false },
        { value: 7, unit: null, label: "Contrôles", approximate: false },
      ],
    } as Block;
    render(editor({ content: { ...content, blocks: [block] } }));
    expect(
      screen.getAllByRole("group", { name: "Nouveau chiffre" }),
    ).toHaveLength(1);
  });

  it("shows the 422 of a figure value under its field", async () => {
    const draft: PageContent = {
      ...content,
      blocks: [
        {
          ...newBlock("key_figures", A),
          items: [{ value: 1, unit: null, label: "Tests", approximate: false }],
        } as Block,
      ],
    };
    resolveWith({
      formError: "Corrigez les champs signalés.",
      blockErrors: { [A]: { "items.0.value": "Valeur invalide." } },
      snapshot: { version: 4, content: draft, saved: false },
      nonce: "n3",
    });
    render(editor({ content: draft }));
    fireEvent.click(screen.getByRole("button", { name: /^Enregistrer/ }));
    await screen.findByRole("alert");
    const [field] = screen.getAllByRole("textbox", { name: "Valeur" });
    expect(field).toHaveAccessibleDescription(
      expect.stringContaining("Valeur invalide."),
    );
  });
});
