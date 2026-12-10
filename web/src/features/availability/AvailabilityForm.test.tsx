// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  AvailabilityForm,
  type AvailabilityFormValues,
} from "./AvailabilityForm";
import { saveAvailability, type FormState } from "./actions";

vi.mock("./actions", () => ({ saveAvailability: vi.fn() }));

const initial: AvailabilityFormValues = {
  status: "available",
  availableFrom: "",
  message: "",
};

function renderForm(overrides: Partial<AvailabilityFormValues> = {}) {
  return render(
    <AvailabilityForm
      initial={{ ...initial, ...overrides }}
      minDate="2026-12-11"
    />,
  );
}

beforeEach(() => {
  // mockReset : aucune reponse « Once » d'un test ne deborde sur le suivant.
  vi.mocked(saveAvailability).mockReset();
  vi.mocked(saveAvailability).mockResolvedValue({ ok: false, errors: {} });
});
afterEach(cleanup);

describe("AvailabilityForm", () => {
  it("offers the three exact status labels in a fieldset", () => {
    renderForm();
    expect(screen.getByRole("radio", { name: "Disponible" })).toBeChecked();
    expect(
      screen.getByRole("radio", { name: "Disponible à partir du" }),
    ).not.toBeChecked();
    expect(screen.getByRole("radio", { name: "En mission" })).not.toBeChecked();
    expect(
      screen.getByRole("radiogroup", { name: "Statut" }),
    ).toBeInTheDocument();
  });

  it("shows the date field only when 'Disponible à partir du' is checked", () => {
    renderForm();
    expect(screen.queryByLabelText("Date de disponibilité")).toBeNull();

    fireEvent.click(
      screen.getByRole("radio", { name: "Disponible à partir du" }),
    );
    const date = screen.getByLabelText("Date de disponibilité");
    expect(date).toHaveAttribute("type", "date");
    expect(date).toHaveAttribute("min", "2026-12-11");

    fireEvent.click(screen.getByRole("radio", { name: "En mission" }));
    expect(screen.queryByLabelText("Date de disponibilité")).toBeNull();
  });

  it("displays the availableFrom error returned by the action under the field", async () => {
    const state: FormState = {
      ok: false,
      errors: { availableFrom: "Indiquez la date de disponibilité." },
    };
    vi.mocked(saveAvailability).mockResolvedValue(state);
    renderForm({ status: "available_from" });

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    const message = await screen.findByText(
      "Indiquez la date de disponibilité.",
    );
    const date = screen.getByLabelText("Date de disponibilité");
    expect(date).toHaveAttribute("aria-invalid", "true");
    expect(date.getAttribute("aria-describedby")).toContain(message.id);
  });

  it("counts characters and flags 141/140 as an error while staying editable", () => {
    renderForm();
    const textarea = screen.getByLabelText("Message (optionnel)");
    expect(screen.getByText("0/140")).toBeInTheDocument();

    fireEvent.change(textarea, { target: { value: "a".repeat(141) } });

    const counter = screen.getByText("141/140");
    expect(counter).toHaveAttribute("aria-live", "polite");
    expect(counter).toHaveAttribute("data-state", "error");
    expect(textarea).toHaveAttribute("aria-invalid", "true");
    expect(textarea).not.toBeDisabled();
    expect(textarea).not.toHaveAttribute("maxlength");
  });

  it("announces success in a status region", async () => {
    vi.mocked(saveAvailability).mockResolvedValue({ ok: true, errors: {} });
    renderForm();
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    expect(await screen.findByText("Disponibilité enregistrée.")).toBeVisible();
    expect(screen.getByRole("status")).toHaveTextContent(
      "Disponibilité enregistrée.",
    );
  });

  it("announces a second successful save again (status emptied while saving)", async () => {
    let resolveSecond: (state: FormState) => void = () => {};
    vi.mocked(saveAvailability)
      .mockResolvedValueOnce({ ok: true, errors: {} })
      .mockImplementationOnce(
        () =>
          new Promise<FormState>((resolve) => {
            resolveSecond = resolve;
          }),
      );
    renderForm();
    const button = screen.getByRole("button", { name: "Enregistrer" });
    fireEvent.click(button);
    await screen.findByText("Disponibilité enregistrée.");

    fireEvent.click(button);

    // Le texte disparait pendant l'enregistrement, puis revient : le lecteur
    // d'ecran annonce l'insertion, meme identique au message precedent.
    // try/finally : une action jamais resolue bloquerait les transitions des
    // tests suivants (React enchevetre les actions asynchrones en cours).
    try {
      await waitFor(() =>
        expect(screen.getByRole("status")).toBeEmptyDOMElement(),
      );
    } finally {
      resolveSecond({ ok: true, errors: {} });
    }
    expect(await screen.findByText("Disponibilité enregistrée.")).toBeVisible();
  });

  // `aria-invalid` n'est pas pris en charge par le role radio (ARIA 1.2) : il
  // est porte par le groupe de radios, et chaque radio renvoie a l'erreur.
  it("marks the status radio group invalid when the status is refused", async () => {
    vi.mocked(saveAvailability).mockResolvedValue({
      ok: false,
      errors: { status: "Choisissez un statut." },
    });
    renderForm();
    const group = screen.getByRole("radiogroup", { name: "Statut" });
    expect(group).not.toHaveAttribute("aria-invalid");

    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    const error = await screen.findByText("Choisissez un statut.");
    expect(group).toHaveAttribute("aria-invalid", "true");
    expect(group.getAttribute("aria-describedby")).toBe(error.id);
    for (const radio of screen.getAllByRole("radio")) {
      expect(radio.getAttribute("aria-describedby")).toBe(error.id);
    }
  });

  it("announces a generic server error in an alert", async () => {
    vi.mocked(saveAvailability).mockResolvedValue({
      ok: false,
      errors: {},
      formError: "Erreur serveur, réessayez.",
    });
    renderForm();
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Erreur serveur, réessayez.",
    );
  });

  it("keeps what the user typed after a failed save", async () => {
    vi.mocked(saveAvailability).mockResolvedValue({
      ok: false,
      errors: { message: "140 caractères maximum." },
    });
    renderForm();
    fireEvent.change(screen.getByLabelText("Message (optionnel)"), {
      target: { value: "Bonjour" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    await screen.findByText("140 caractères maximum.");
    expect(screen.getByLabelText("Message (optionnel)")).toHaveValue("Bonjour");
  });

  it("renders the save button disabled on the server render", () => {
    const html = renderToString(
      <AvailabilityForm initial={initial} minDate="2026-12-11" />,
    );
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Enregistrer<\/button>/);
  });

  it("enables the save button once mounted and posts natively at worst", () => {
    renderForm();
    expect(screen.getByRole("button", { name: "Enregistrer" })).toBeEnabled();
    expect(document.querySelector("form")).toHaveAttribute("method", "post");
  });
});
