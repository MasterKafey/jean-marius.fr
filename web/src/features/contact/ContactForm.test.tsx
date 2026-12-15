// @vitest-environment jsdom
import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { submitContact } from "./actions";
import { ContactForm } from "./ContactForm";
import { INITIAL_CONTACT_STATE, type ContactState } from "./messages";

vi.mock("./actions", () => ({ submitContact: vi.fn() }));

// Widget ALTCHA factice : un element `altcha-widget` qui ne resout rien. Comme
// le vrai, il pose en DOM leger une case `required` (jamais cochee ici) : elle
// bloquerait l'envoi si le widget etait dans le formulaire. Le vrai widget est
// teste dans ContactForm.altcha.test.tsx.
const verifyWidget = vi.hoisted(() => vi.fn());
const resetWidget = vi.hoisted(() => vi.fn());
vi.mock("altcha", () => {
  if (!customElements.get("altcha-widget")) {
    customElements.define(
      "altcha-widget",
      class extends HTMLElement {
        connectedCallback() {
          const checkbox = document.createElement("input");
          checkbox.type = "checkbox";
          checkbox.required = true;
          this.append(checkbox);
        }
        reset() {
          resetWidget();
        }
        verify() {
          verifyWidget();
        }
      },
    );
  }
  return {};
});

const DATA_SENTENCE =
  "Vos données servent uniquement à vous répondre. Elles sont supprimées au bout de 12 mois.";
const SENT =
  "Merci, votre message est bien parti. Je vous réponds sous 48 heures ouvrées.";
const DOWN =
  "Le message n'a pas pu être envoyé. Réessayez dans quelques minutes.";

const typed = {
  name: "Claire Martin",
  email: "claire@example.com",
  subject: "Un projet de refonte",
  message: "Bonjour,\nj'ai un projet.",
};

function resolveWith(state: Partial<ContactState>) {
  vi.mocked(submitContact).mockResolvedValue({
    ...INITIAL_CONTACT_STATE,
    ...state,
  });
}

function fill() {
  fireEvent.change(screen.getByLabelText("Nom"), {
    target: { value: typed.name },
  });
  fireEvent.change(screen.getByLabelText("E-mail"), {
    target: { value: typed.email },
  });
  fireEvent.change(screen.getByLabelText("Objet"), {
    target: { value: typed.subject },
  });
  fireEvent.change(screen.getByLabelText("Message"), {
    target: { value: typed.message },
  });
}

function send() {
  fireEvent.click(screen.getByRole("button", { name: "Envoyer" }));
}

beforeEach(() => resolveWith({ status: "sent" }));
afterEach(cleanup);

describe("ContactForm", () => {
  it("submits without JavaScript", () => {
    // Comme une vraie reference d'action serveur : React rend alors un envoi
    // natif (POST multipart vers la page, identifiant d'action en champ cache).
    const encode = () => {
      const data = new FormData();
      data.set("$ACTION_ID_contact", "");
      return {
        name: "$ACTION_REF_1",
        method: "POST",
        encType: "multipart/form-data",
        data,
      };
    };
    const reference = submitContact as unknown as Record<string, unknown>;
    const bind = Function.prototype.bind;
    reference.$$FORM_ACTION = encode;
    reference.bind = (...args: unknown[]) =>
      Object.assign(bind.apply(submitContact, args as [unknown]), {
        $$FORM_ACTION: encode,
      });
    try {
      const html = renderToString(<ContactForm token="1797076800.sig" />);
      expect(html).toMatch(/<form[^>]*method="post"/i);
      expect(html).toMatch(/<form[^>]*action=""/);
      expect(html).toMatch(/<input[^>]*name="\$ACTION_ID_contact"/);
      expect(html).toMatch(
        /<input[^>]*type="hidden"[^>]*name="token"[^>]*value="1797076800.sig"/,
      );
      // Envoi natif possible avant l'hydratation : le bouton n'est pas bloque.
      expect(html).not.toMatch(/<button[^>]*disabled[^>]*>Envoyer/);
      // Le widget de preuve de travail n'existe que cote client.
      expect(html).not.toContain("altcha");
    } finally {
      delete reference.$$FORM_ACTION;
      delete reference.bind;
    }
  });

  it("shows the visible labels, required fields and API lengths", () => {
    render(<ContactForm token="tok" />);
    const name = screen.getByLabelText("Nom");
    const email = screen.getByLabelText("E-mail");
    const subject = screen.getByLabelText("Objet");
    const message = screen.getByLabelText("Message");
    for (const field of [name, email, subject, message]) {
      expect(field).toBeRequired();
    }
    expect(name).toHaveAttribute("maxLength", "100");
    expect(name).toHaveAttribute("autoComplete", "name");
    expect(email).toHaveAttribute("type", "email");
    expect(email).toHaveAttribute("autoComplete", "email");
    expect(subject).toHaveAttribute("maxLength", "150");
    expect(subject).toHaveAttribute("autoComplete", "off");
    expect(message.tagName).toBe("TEXTAREA");
    expect(message).toHaveAttribute("maxLength", "5000");
    expect(screen.getByText(DATA_SENTENCE)).toBeVisible();
  });

  it("hides the website trap from people and keyboards", () => {
    render(<ContactForm token="tok" />);
    const trap = document.querySelector<HTMLInputElement>(
      'input[name="website"]',
    );
    expect(trap).not.toBeNull();
    expect(trap).toHaveAttribute("tabIndex", "-1");
    expect(trap).toHaveAttribute("autoComplete", "off");
    expect(trap?.closest('[aria-hidden="true"]')).not.toBeNull();
    expect(screen.queryByRole("textbox", { name: /Site web/ })).toBeNull();
    expect(screen.getByLabelText("Site web (laissez vide)")).toBe(trap);
  });

  it("sends the typed values, the token and the empty trap", async () => {
    render(<ContactForm token="tok" />);
    fill();
    send();
    await vi.waitFor(() => expect(submitContact).toHaveBeenCalledTimes(1));
    const data = vi.mocked(submitContact).mock.calls[0]?.[1] as FormData;
    expect(Object.fromEntries(data)).toEqual({
      ...typed,
      website: "",
      token: "tok",
    });
  });

  it("disables the button while sending", async () => {
    let finish: (state: ContactState) => void = () => {};
    vi.mocked(submitContact).mockReturnValue(
      new Promise<ContactState>((resolve) => {
        finish = resolve;
      }),
    );
    render(<ContactForm token="tok" />);
    fill();
    send();
    await vi.waitFor(() =>
      expect(screen.getByRole("button", { name: "Envoyer" })).toBeDisabled(),
    );
    send();
    expect(submitContact).toHaveBeenCalledTimes(1);
    // Une action jamais terminee bloquerait les transitions des tests suivants.
    finish({ ...INITIAL_CONTACT_STATE, status: "sent" });
    expect(await screen.findByRole("status")).toBeInTheDocument();
  });

  it("keeps the typed message when the API refuses or is down", async () => {
    resolveWith({
      status: "failed",
      values: typed,
      errors: { email: "Adresse e-mail invalide." },
      formError: "Corrigez les champs signalés.",
    });
    render(<ContactForm token="tok" />);
    fill();
    send();

    const email = screen.getByLabelText("E-mail");
    await vi.waitFor(() =>
      expect(email).toHaveAttribute("aria-invalid", "true"),
    );
    expect(email).toHaveAccessibleDescription("Adresse e-mail invalide.");
    expect(email).toHaveFocus();
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Corrigez les champs signalés.",
    );
    expect(screen.getByLabelText("Message")).toHaveValue(typed.message);
    expect(screen.getByLabelText("Nom")).toHaveValue(typed.name);

    resolveWith({ status: "failed", values: typed, formError: DOWN });
    send();

    await vi.waitFor(() =>
      expect(screen.getByRole("alert")).toHaveTextContent(DOWN),
    );
    expect(screen.getByLabelText("E-mail")).not.toHaveAttribute("aria-invalid");
    expect(screen.getByLabelText("Message")).toHaveValue(typed.message);
    expect(screen.getByLabelText("Objet")).toHaveValue(typed.subject);
  });

  it("replaces the form with the exact confirmation and focuses it", async () => {
    render(<ContactForm token="tok" />);
    fill();
    send();

    const status = await screen.findByRole("status");
    expect(status).toHaveTextContent(SENT);
    // L'effet qui donne le focus suit le rendu de la confirmation.
    await waitFor(() => expect(status).toHaveFocus());
    expect(screen.queryByLabelText("Message")).toBeNull();
    expect(screen.queryByRole("button", { name: "Envoyer" })).toBeNull();
    expect(screen.getByText(DATA_SENTENCE)).toBeVisible();
  });

  it("sends the renewed token after a stale one, with the message kept", async () => {
    const stale =
      "La page est restée ouverte longtemps : vérifiez votre message puis renvoyez-le.";
    resolveWith({
      status: "failed",
      values: typed,
      formError: stale,
      token: "1797083700.fresh",
    });
    render(<ContactForm token="1797076800.old" />);
    fill();
    send();

    await vi.waitFor(() =>
      expect(screen.getByRole("alert")).toHaveTextContent(stale),
    );
    expect(screen.getByLabelText("Message")).toHaveValue(typed.message);
    expect(document.querySelector('input[name="token"]')).toHaveValue(
      "1797083700.fresh",
    );

    resolveWith({ status: "sent" });
    send();
    await screen.findByRole("status");
    const data = vi.mocked(submitContact).mock.calls[1]?.[1] as FormData;
    expect(data.get("token")).toBe("1797083700.fresh");
  });

  it("disables the form when no new token could be fetched", async () => {
    resolveWith({ status: "failed", values: typed, token: null });
    render(<ContactForm token="1797076800.old" />);
    fill();
    send();

    expect(
      await screen.findByText(
        "Le formulaire est momentanément indisponible. Écrivez-moi via Malt en attendant.",
      ),
    ).toBeVisible();
    expect(screen.getByRole("button", { name: "Envoyer" })).toBeDisabled();
    expect(screen.getByLabelText("Message")).toHaveValue(typed.message);
  });

  it("without a form token, disables the form and points to Malt", () => {
    render(<ContactForm token={null} />);
    expect(
      screen.getByText(
        "Le formulaire est momentanément indisponible. Écrivez-moi via Malt en attendant.",
      ),
    ).toBeVisible();
    expect(screen.getByRole("button", { name: "Envoyer" })).toBeDisabled();
    expect(screen.getByLabelText("Message")).toBeDisabled();
  });

  describe("with the ALTCHA proof of work", () => {
    beforeEach(() => {
      verifyWidget.mockClear();
      resetWidget.mockClear();
    });

    function emitState(element: HTMLElement, state: string, payload?: string) {
      act(() => {
        element.dispatchEvent(
          new CustomEvent("statechange", { detail: { state, payload } }),
        );
      });
    }

    async function widget(): Promise<HTMLElement> {
      const element = await waitFor(() => {
        const found = document.querySelector<HTMLElement>("altcha-widget");
        if (found === null) throw new Error("widget not loaded yet");
        return found;
      });
      // L'ecoute de `statechange` se pose dans un effet, apres l'affichage du
      // widget : on vide les effets en attente avant d'emettre un etat, sinon
      // l'evenement peut partir avant l'ecoute (test instable en CI).
      await act(async () => {});
      return element;
    }

    it("loads an invisible widget, served by the site, solving on load", async () => {
      render(<ContactForm token="tok" />);
      const element = await widget();

      // Hors du formulaire : sa case `required` n'entre pas dans la validation.
      expect(element.closest("form")).toBeNull();
      expect(element.closest("[hidden]")).not.toBeNull();
      expect(element).toHaveAttribute("challengeurl", "/contact/challenge");
      expect(element).toHaveAttribute("auto", "onload");
      // Aucun service ALTCHA heberge : ni verification distante, ni Sentinel.
      for (const name of ["verifyurl", "sentinel", "spamfilter", "floating"]) {
        expect(element).not.toHaveAttribute(name);
      }
      const strings = JSON.parse(element.getAttribute("strings") ?? "{}");
      expect(strings.label).toBe("Je ne suis pas un robot");
      expect(strings.error).toBe(
        "La vérification a échoué. Réessayez plus tard.",
      );
      expect(JSON.stringify(strings)).not.toContain("http");
    });

    it("never blocks the submit while the proof is not ready", async () => {
      render(<ContactForm token="tok" />);
      const element = await widget();
      emitState(element, "verifying");
      fill();
      expect(
        document.querySelector<HTMLFormElement>("form")?.checkValidity(),
      ).toBe(true);
      send();

      await vi.waitFor(() => expect(submitContact).toHaveBeenCalledTimes(1));
      const data = vi.mocked(submitContact).mock.calls[0]?.[1] as FormData;
      expect(data.has("altcha")).toBe(false);
    });

    it("sends the proof once the widget has solved it", async () => {
      render(<ContactForm token="tok" />);
      const element = await widget();
      // Ce qu'emet le vrai widget une fois la preuve trouvee.
      emitState(element, "verified", "cHJldXZl");
      fill();
      send();

      await vi.waitFor(() => expect(submitContact).toHaveBeenCalledTimes(1));
      const data = vi.mocked(submitContact).mock.calls[0]?.[1] as FormData;
      expect(data.getAll("altcha")).toEqual(["cHJldXZl"]);
    });

    it("forgets the proof once it expires or the widget fails", async () => {
      render(<ContactForm token="tok" />);
      const element = await widget();
      emitState(element, "verified", "cHJldXZl");
      expect(document.querySelector('input[name="altcha"]')).toHaveValue(
        "cHJldXZl",
      );
      emitState(element, "expired");
      expect(document.querySelector('input[name="altcha"]')).toBeNull();
      emitState(element, "verified", "bm91dmVsbGU=");
      emitState(element, "error");
      expect(document.querySelector('input[name="altcha"]')).toBeNull();
    });

    it("solves a new proof after a refused send: each proof serves once", async () => {
      resolveWith({ status: "failed", values: typed, formError: DOWN });
      render(<ContactForm token="tok" />);
      const element = await widget();
      emitState(element, "verified", "cHJldXZl");
      fill();
      send();

      await vi.waitFor(() =>
        expect(screen.getByRole("alert")).toHaveTextContent(DOWN),
      );
      await vi.waitFor(() => expect(verifyWidget).toHaveBeenCalledTimes(1));
      expect(resetWidget).toHaveBeenCalledTimes(1);
      expect(resetWidget.mock.invocationCallOrder[0]).toBeLessThan(
        verifyWidget.mock.invocationCallOrder[0] ?? 0,
      );
      // La preuve consommee ne repart pas avec l'envoi suivant.
      expect(document.querySelector('input[name="altcha"]')).toBeNull();
    });
  });
});
