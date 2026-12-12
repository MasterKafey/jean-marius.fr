// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { submitContact } from "./actions";
import { ContactForm } from "./ContactForm";
import { INITIAL_CONTACT_STATE } from "./messages";

// Le VRAI widget `altcha` (pas de faux) : il pose en DOM leger une case a
// cocher `required`, qui bloquerait la validation native du formulaire s'il en
// faisait partie. Sans `Worker` (jsdom), il resout sur le fil principal.
vi.mock("./actions", () => ({ submitContact: vi.fn() }));

type Widget = HTMLElement & { getState: () => string };

function fill() {
  const values: Record<string, string> = {
    Nom: "Claire Martin",
    "E-mail": "claire@example.com",
    Objet: "Un projet de refonte",
    Message: "Bonjour,\nj'ai un projet.",
  };
  for (const [label, value] of Object.entries(values)) {
    fireEvent.change(screen.getByLabelText(label), { target: { value } });
  }
}

async function widgetInState(state: string): Promise<Widget> {
  return vi.waitFor(
    () => {
      const element = document.querySelector<Widget>("altcha-widget");
      if (element === null || typeof element.getState !== "function") {
        throw new Error("widget not loaded yet");
      }
      expect(element.getState()).toBe(state);
      return element;
    },
    { timeout: 5000 },
  );
}

async function sha256Hex(text: string): Promise<string> {
  const digest = await crypto.subtle.digest(
    "SHA-256",
    new TextEncoder().encode(text),
  );
  return Array.from(new Uint8Array(digest), (byte) =>
    byte.toString(16).padStart(2, "0"),
  ).join("");
}

beforeEach(() => {
  vi.mocked(submitContact).mockResolvedValue({
    ...INITIAL_CONTACT_STATE,
    status: "sent",
  });
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.mocked(submitContact).mockReset();
});

describe("ContactForm with the real ALTCHA widget", () => {
  it("submits without a proof when the challenge relay answers 503", async () => {
    const fetchMock = vi.fn(
      async () => new Response("indisponible", { status: 503 }),
    );
    vi.stubGlobal("fetch", fetchMock);
    const alertMock = vi.fn();
    vi.stubGlobal("alert", alertMock);
    render(<ContactForm token="tok" />);
    const widget = await widgetInState("error");
    expect(fetchMock).toHaveBeenCalled();

    // La case `required` du widget existe bien, non cochee, mais hors du form.
    const checkbox = widget.querySelector<HTMLInputElement>(
      'input[type="checkbox"]',
    );
    expect(checkbox?.required).toBe(true);
    expect(checkbox?.checked).toBe(false);

    const form = document.querySelector<HTMLFormElement>("form");
    expect(form).not.toBeNull();
    fill();
    expect(form?.checkValidity()).toBe(true);
    const submitted = vi.fn();
    form?.addEventListener("submit", submitted);
    fireEvent.click(screen.getByRole("button", { name: "Envoyer" }));

    expect(submitted).toHaveBeenCalledTimes(1);
    await vi.waitFor(() => expect(submitContact).toHaveBeenCalledTimes(1));
    const data = vi.mocked(submitContact).mock.calls[0]?.[1] as FormData;
    expect(data.has("altcha")).toBe(false);
    expect(alertMock).not.toHaveBeenCalled();
  });

  it("sends the solved proof in the form's hidden `altcha` field", async () => {
    // Defi fictif minuscule : le widget ne verifie pas la signature.
    const salt = "sel-de-test-0123";
    const challenge = await sha256Hex(`${salt}7`);
    vi.stubGlobal(
      "fetch",
      vi.fn(async () =>
        Response.json({
          algorithm: "SHA-256",
          challenge,
          maxnumber: 50,
          salt,
          signature: "signature-fictive",
        }),
      ),
    );
    render(<ContactForm token="tok" />);
    await widgetInState("verified");

    const proof = await vi.waitFor(() => {
      const input = document.querySelector<HTMLInputElement>(
        'form input[type="hidden"][name="altcha"]',
      );
      if (input === null) throw new Error("no proof yet");
      return input.value;
    });
    expect(JSON.parse(atob(proof))).toMatchObject({ number: 7, salt });

    fill();
    fireEvent.click(screen.getByRole("button", { name: "Envoyer" }));
    await vi.waitFor(() => expect(submitContact).toHaveBeenCalledTimes(1));
    const data = vi.mocked(submitContact).mock.calls[0]?.[1] as FormData;
    expect(data.getAll("altcha")).toEqual([proof]);
  });
});
