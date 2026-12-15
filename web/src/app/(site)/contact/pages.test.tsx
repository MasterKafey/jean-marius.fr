// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { getAvailability } from "@/features/availability/getAvailability";
import { getFormToken } from "@/features/contact/formToken";
import { richText } from "@/features/pages/fixtures";
import { getPage, type PublicPage } from "@/features/pages/getPage";
import LegalPage, {
  generateMetadata as legalMetadata,
} from "../mentions-legales/page";
import ContactPage, { generateMetadata as contactMetadata } from "./page";

vi.mock("next/server", () => ({ connection: vi.fn(async () => {}) }));
vi.mock("@/features/pages/getPage", () => ({ getPage: vi.fn() }));
vi.mock("@/features/availability/getAvailability", () => ({
  getAvailability: vi.fn(),
}));
vi.mock("@/features/contact/formToken", () => ({ getFormToken: vi.fn() }));
vi.mock("@/features/contact/actions", () => ({ submitContact: vi.fn() }));

function page(over: Partial<PublicPage> = {}): PublicPage {
  return {
    key: "contact",
    seoTitle: null,
    description: "",
    blocks: [],
    ...over,
  };
}

/** Position relative de deux noeuds dans le document. */
function before(a: Node, b: Node): boolean {
  return Boolean(
    a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING,
  );
}

beforeEach(() => {
  vi.stubEnv("SITE_URL", "https://jean-marius.fr");
  vi.mocked(getFormToken).mockResolvedValue("1797076800.sig");
  vi.mocked(getAvailability).mockResolvedValue({
    status: "available",
    effectiveStatus: "available",
    availableFrom: null,
    message: null,
    updatedAt: "2026-12-10T10:00:00+00:00",
  });
});
afterEach(cleanup);

describe("contact page", () => {
  it("renders the blocks, then the form, the availability and Malt", async () => {
    vi.mocked(getPage).mockResolvedValue(
      page({ blocks: [richText({ title: "Parlons de votre projet" })] }),
    );
    render(await ContactPage());

    expect(getPage).toHaveBeenCalledWith("contact");
    const main = document.querySelector("main#contenu");
    expect(main).not.toBeNull();
    const block = screen.getByRole("heading", {
      level: 2,
      name: "Parlons de votre projet",
    });
    const message = screen.getByLabelText("Message");
    const data = screen.getByText(
      "Vos données servent uniquement à vous répondre. Elles sont supprimées au bout de 12 mois.",
    );
    const availability = screen.getByText("Disponible");
    const malt = screen.getByRole("link", { name: "Malt" });
    expect(before(block, message)).toBe(true);
    expect(before(message, data)).toBe(true);
    expect(before(data, availability)).toBe(true);
    expect(before(availability, malt)).toBe(true);
    expect(malt).toHaveAttribute(
      "href",
      "https://www.malt.fr/profile/jeanmarius",
    );
    expect(screen.getByRole("link", { name: "LinkedIn" })).toHaveAttribute(
      "href",
      "https://www.linkedin.com/in/jean-marius",
    );
    expect(
      document.querySelector('input[name="token"]') as HTMLInputElement,
    ).toHaveValue("1797076800.sig");
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("titles the page « Contact » while it has no block", async () => {
    vi.mocked(getPage).mockResolvedValue(page());
    render(await ContactPage());
    expect(
      screen.getByRole("heading", { level: 1, name: "Contact" }),
    ).toBeVisible();
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("stays usable when the API is down: title, note and Malt", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    vi.mocked(getFormToken).mockResolvedValue(null);
    vi.mocked(getAvailability).mockResolvedValue(null);
    render(await ContactPage());
    expect(
      screen.getByRole("heading", { level: 1, name: "Contact" }),
    ).toBeVisible();
    expect(
      screen.getByText(
        "Le formulaire est momentanément indisponible. Écrivez-moi via Malt en attendant.",
      ),
    ).toBeVisible();
    expect(screen.getByRole("button", { name: "Envoyer" })).toBeDisabled();
    expect(screen.getByRole("link", { name: "Malt" })).toBeVisible();
    expect(screen.queryByText("Disponible")).toBeNull();
  });

  it("metadata use the page, or the label when the API is down", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ seoTitle: "Écrire à Jean" }));
    await expect(contactMetadata()).resolves.toEqual({
      title: { absolute: "Écrire à Jean" },
      alternates: { canonical: "https://jean-marius.fr/contact" },
    });
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(contactMetadata()).resolves.toEqual({
      title: "Contact",
      alternates: { canonical: "https://jean-marius.fr/contact" },
    });
  });
});

describe("mentions légales page", () => {
  it("shows the fallback while the page has no block", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ key: "mentions-legales" }));
    render(await LegalPage());
    expect(getPage).toHaveBeenCalledWith("mentions-legales");
    expect(
      screen.getByRole("heading", { level: 1, name: "Mentions légales" }),
    ).toBeVisible();
    expect(
      screen.getByText("Les mentions légales sont en cours de rédaction."),
    ).toBeVisible();
    expect(document.querySelector("main#contenu")).not.toBeNull();
  });

  it("renders the blocks Jean wrote", async () => {
    vi.mocked(getPage).mockResolvedValue(
      page({
        key: "mentions-legales",
        blocks: [richText({ title: "Éditeur du site" })],
      }),
    );
    render(await LegalPage());
    expect(
      screen.getByRole("heading", { level: 2, name: "Éditeur du site" }),
    ).toBeVisible();
    expect(
      screen.queryByText("Les mentions légales sont en cours de rédaction."),
    ).toBeNull();
  });

  it("throws when the API is down: no fake legal notice", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(LegalPage()).rejects.toThrow();
    await expect(legalMetadata()).resolves.toEqual({
      title: "Mentions légales",
      alternates: { canonical: "https://jean-marius.fr/mentions-legales" },
    });
  });
});
