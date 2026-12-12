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
import { CaseStudyForm, type CaseStudyFormProps } from "./CaseStudyForm";
import { saveCaseStudy } from "./actions";
import {
  caseStudyContent,
  caseStudyFormData,
  EMPTY_CASE_STUDY_VALUES,
  formFieldPath,
  toFormValues,
} from "./fields";
import { CASE_STUDY_ID, FULL_CONTENT, payloadOf } from "./fixtures";
import { INITIAL_CASE_STUDY_STATE, type CaseStudyFormState } from "./messages";

vi.mock("./actions", () => ({ saveCaseStudy: vi.fn() }));
vi.mock("@/features/articles/actions", () => ({
  renderPreview: vi.fn(),
  uploadCover: vi.fn(),
}));

const props: CaseStudyFormProps = {
  caseStudy: { id: CASE_STUDY_ID, version: 4, status: "draft" },
  role: "owner",
  initial: toFormValues(FULL_CONTENT),
};

function renderForm(overrides: Partial<CaseStudyFormProps> = {}) {
  return render(<CaseStudyForm {...props} {...overrides} />);
}

function resolveWith(state: Partial<CaseStudyFormState>) {
  vi.mocked(saveCaseStudy).mockResolvedValue({
    ...INITIAL_CASE_STUDY_STATE,
    ...state,
  });
}

function save() {
  fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
}

function sentData(): FormData {
  return vi.mocked(saveCaseStudy).mock.calls[0]?.[1] as FormData;
}

function figureGroups(): HTMLElement[] {
  return screen
    .getAllByRole("group")
    .filter((group) =>
      /^(Chiffre \d+|Nouveau chiffre)$/.test(
        group.querySelector("legend")?.textContent ?? "",
      ),
    );
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("CaseStudyForm", () => {
  it("shows every field with its exact label", () => {
    renderForm();
    for (const label of [
      "Titre",
      "Titre de référencement (optionnel)",
      "Slug",
      "Description",
      "Client",
      "Période",
      "Rôle",
      "Résumé",
      "Contenu (Markdown)",
      "Stack (une technologie par ligne)",
      "Image de couverture",
      "Texte alternatif",
    ]) {
      expect(screen.getByLabelText(label)).toBeInTheDocument();
    }
    expect(screen.getByRole("group", { name: "Liens" })).toBeInTheDocument();
    expect(screen.getByRole("group", { name: "Chiffres" })).toBeInTheDocument();
  });

  it("round trip: a submit without edits sends back the rendered case study", async () => {
    renderForm();

    save();

    await vi.waitFor(() => expect(saveCaseStudy).toHaveBeenCalledTimes(1));
    expect(caseStudyContent(sentData())).toEqual(payloadOf(FULL_CONTENT));
    expect(sentData().get("version")).toBe("4");
    expect(sentData().get("id")).toBe(CASE_STUDY_ID);
  });

  it("stack textarea maps to list: one technology per line", async () => {
    renderForm();
    const stack = screen.getByLabelText("Stack (une technologie par ligne)");
    expect(stack.tagName).toBe("TEXTAREA");
    expect(stack).toHaveValue("PHP 8.4\nNext.js\nPostgreSQL");

    fireEvent.change(stack, { target: { value: " Go \r\n\r\nRust\n" } });
    save();

    await vi.waitFor(() => expect(saveCaseStudy).toHaveBeenCalled());
    expect(caseStudyContent(sentData()).stack).toEqual(["Go", "Rust"]);
  });
});

describe("FiguresField", () => {
  it("one numbered fieldset per figure, plus an empty one to add a figure", () => {
    renderForm();
    const groups = figureGroups();
    expect(groups.map((g) => g.querySelector("legend")?.textContent)).toEqual([
      "Chiffre 1",
      "Chiffre 2",
      "Nouveau chiffre",
    ]);
    const first = within(groups[0]!);
    expect(first.getByLabelText("Valeur")).toHaveValue("86,84");
    expect(first.getByLabelText("Unité")).toHaveValue("%");
    expect(first.getByLabelText("Valeur approchée")).not.toBeChecked();
    expect(first.getByLabelText("Libellé")).toHaveValue("Couverture de tests");
    expect(first.getByLabelText("Date du chiffre")).toHaveAttribute(
      "type",
      "date",
    );
    expect(first.getByLabelText("Date du chiffre")).toHaveValue("2026-11-30");
    expect(first.getByLabelText("Source (https)")).toHaveValue(
      "https://archilan.fr/qualite",
    );
    expect(within(groups[1]!).getByLabelText("Valeur approchée")).toBeChecked();
  });

  it("figure value accepts decimal comma", async () => {
    renderForm({ initial: EMPTY_CASE_STUDY_VALUES, caseStudy: null });
    const added = within(figureGroups()[0]!);

    fireEvent.change(added.getByLabelText("Valeur"), {
      target: { value: "12,5" },
    });
    fireEvent.change(added.getByLabelText("Libellé"), {
      target: { value: "Délai moyen" },
    });
    fireEvent.change(added.getByLabelText("Date du chiffre"), {
      target: { value: "2026-11-01" },
    });

    // Le groupe rempli devient « Chiffre 1 », un nouveau groupe vide suit.
    expect(
      figureGroups().map((g) => g.querySelector("legend")?.textContent),
    ).toEqual(["Chiffre 1", "Nouveau chiffre"]);

    save();
    await vi.waitFor(() => expect(saveCaseStudy).toHaveBeenCalled());
    expect(caseStudyContent(sentData()).figures).toEqual([
      {
        value: 12.5,
        unit: null,
        approximate: false,
        label: "Délai moyen",
        asOf: "2026-11-01",
        sourceUrl: null,
      },
    ]);
  });

  it("sends a non-numeric value as typed", async () => {
    renderForm();
    fireEvent.change(within(figureGroups()[0]!).getByLabelText("Valeur"), {
      target: { value: "beaucoup" },
    });
    save();
    await vi.waitFor(() => expect(saveCaseStudy).toHaveBeenCalled());
    expect(caseStudyContent(sentData()).figures[0]?.value).toBe("beaucoup");
  });

  it("puts « Valeur invalide. » under the value of the figure, and focuses it", async () => {
    resolveWith({
      errors: { "figures[1].value": "Valeur invalide." },
      formError: "Corrigez les champs signalés.",
    });
    renderForm();

    save();

    const message = await screen.findByText("Valeur invalide.");
    const value = within(figureGroups()[1]!).getByLabelText("Valeur");
    expect(value).toHaveAttribute("aria-invalid", "true");
    expect(value.getAttribute("aria-describedby")).toContain(message.id);
    expect(document.activeElement).toBe(value);
  });
});

describe("violations after a blank item is dropped", () => {
  /**
   * Comme l'API : la violation porte l'indice de la liste envoyee (sans les
   * groupes vides), et l'action la ramene au groupe du formulaire.
   */
  function refuseFirstSent(path: string, message: string) {
    vi.mocked(saveCaseStudy).mockImplementation(async (_prev, data) => {
      const { kept } = caseStudyFormData(data);
      return {
        ...INITIAL_CASE_STUDY_STATE,
        errors: { [formFieldPath(path, kept)]: message },
        formError: "Corrigez les champs signalés.",
      };
    });
  }

  function clear(group: HTMLElement, labels: readonly string[]) {
    for (const label of labels) {
      fireEvent.change(within(group).getByLabelText(label), {
        target: { value: "" },
      });
    }
  }

  it("shows a figure error in the fieldset it came from", async () => {
    refuseFirstSent(
      "figures[0].asOf",
      "La date ne peut pas être dans le futur.",
    );
    renderForm();
    // Jean vide le chiffre 1 pour le supprimer : seul le chiffre 2 part.
    clear(figureGroups()[0]!, [
      "Valeur",
      "Unité",
      "Libellé",
      "Date du chiffre",
      "Source (https)",
    ]);

    save();

    const message = await screen.findByText(
      "La date ne peut pas être dans le futur.",
    );
    const [first, second] = figureGroups();
    expect(within(second!).getByLabelText("Date du chiffre")).toHaveAttribute(
      "aria-describedby",
      message.id,
    );
    expect(
      within(first!).getByLabelText("Date du chiffre"),
    ).not.toHaveAttribute("aria-invalid");
  });

  it("shows a link error in the fieldset it came from", async () => {
    refuseFirstSent("links[0].href", "Lien invalide.");
    renderForm();
    const links = within(screen.getByRole("group", { name: "Liens" }));
    const [firstLink] = links
      .getAllByRole("group")
      .filter((g) => g.querySelector("legend")?.textContent === "Lien 1");
    clear(firstLink!, ["Libellé du lien", "Lien"]);

    save();

    const message = await screen.findByText("Lien invalide.");
    const hrefs = links.getAllByLabelText("Lien");
    expect(hrefs[1]).toHaveAttribute("aria-describedby", message.id);
    expect(hrefs[0]).not.toHaveAttribute("aria-invalid");
  });
});

describe("links", () => {
  it("one fieldset per link, plus an empty one", () => {
    renderForm();
    const links = within(screen.getByRole("group", { name: "Liens" }));
    const legends = links
      .getAllByRole("group")
      .map((g) => g.querySelector("legend")?.textContent);
    expect(legends).toEqual(["Lien 1", "Lien 2", "Nouveau lien"]);
    expect(links.getAllByLabelText("Libellé du lien")[0]).toHaveValue(
      "Le site",
    );
    expect(links.getAllByLabelText("Lien")[1]).toHaveValue("/offre");
  });

  it("shows a link violation under its field", async () => {
    resolveWith({
      errors: {
        "links[0].href":
          "Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:.",
      },
      formError: "Corrigez les champs signalés.",
    });
    renderForm();
    save();
    const message = await screen.findByText(/^Lien invalide/);
    const href = within(
      screen.getByRole("group", { name: "Liens" }),
    ).getAllByLabelText("Lien")[0]!;
    expect(href.getAttribute("aria-describedby")).toContain(message.id);
  });
});

describe("saving", () => {
  it("announces « Étude de cas enregistrée. »", async () => {
    resolveWith({ message: "Étude de cas enregistrée." });
    renderForm();
    save();
    // La region existe des le rendu : on attend le message, pas la region.
    await vi.waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Étude de cas enregistrée.",
      ),
    );
  });

  it("hides « Proposer comme révision » from Jean while a revision is pending", () => {
    renderForm({
      caseStudy: { id: CASE_STUDY_ID, version: 4, status: "published" },
      pendingRevision: true,
    });
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
    expect(
      screen.getByText(
        "Une révision est en attente : approuvez-la ou refusez-la avant d'en proposer une autre.",
      ),
    ).toBeVisible();
  });

  it("offers « Proposer comme révision » to Jean on a published case study", () => {
    renderForm({
      caseStudy: { id: CASE_STUDY_ID, version: 4, status: "published" },
    });
    expect(
      screen.getByLabelText("Proposer comme révision"),
    ).toBeInTheDocument();
    cleanup();
    renderForm({
      role: "agent",
      caseStudy: { id: CASE_STUDY_ID, version: 4, status: "published" },
    });
    expect(screen.queryByLabelText("Proposer comme révision")).toBeNull();
  });

  it("disables Enregistrer before hydration", () => {
    const html = renderToString(<CaseStudyForm {...props} />);
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Enregistrer<\/button>/);
  });
});
