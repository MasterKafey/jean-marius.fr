// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { getAvailability } from "@/features/availability/getAvailability";
import { cta, hero } from "@/features/pages/fixtures";
import { getPage, type PublicPage } from "@/features/pages/getPage";
import AboutPage, { generateMetadata as aboutMetadata } from "./a-propos/page";
import SiteError from "./error";
import OfferPage, { generateMetadata as offerMetadata } from "./offre/page";
import HomePage, { generateMetadata as homeMetadata } from "./page";

vi.mock("next/server", () => ({ connection: vi.fn(async () => {}) }));
vi.mock("@/features/pages/getPage", () => ({ getPage: vi.fn() }));
vi.mock("@/features/availability/getAvailability", () => ({
  getAvailability: vi.fn(),
}));

function page(over: Partial<PublicPage> = {}): PublicPage {
  return {
    key: "accueil",
    seoTitle: null,
    description: "Une description.",
    blocks: [hero()],
    ...over,
  };
}

beforeEach(() => {
  vi.stubEnv("SITE_URL", "https://jean-marius.fr");
  vi.mocked(getAvailability).mockResolvedValue(null);
});
afterEach(cleanup);

describe("home page", () => {
  function types(): string[] {
    return Array.from(
      document.querySelectorAll('script[type="application/ld+json"]'),
    ).map((s) => JSON.parse(s.textContent ?? "")["@type"]);
  }

  it("embeds the Person and ProfessionalService JSON-LD", async () => {
    vi.mocked(getPage).mockResolvedValue(page());
    render(await HomePage());
    expect(types()).toEqual(["Person", "ProfessionalService"]);
  });

  it("embeds them on the static fallback too", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    render(await HomePage());
    expect(types()).toEqual(["Person", "ProfessionalService"]);
  });

  it("reads the accueil page and renders its blocks", async () => {
    vi.mocked(getPage).mockResolvedValue(page());
    render(await HomePage());
    expect(getPage).toHaveBeenCalledWith("accueil");
    expect(
      screen.getByRole("heading", {
        level: 1,
        name: "J'installe l'ingénierie assistée par agents.",
      }),
    ).toBeInTheDocument();
    expect(document.querySelector("main#contenu")).not.toBeNull();
  });

  it("home falls back to static hero when API is down", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    render(await HomePage());
    expect(
      screen.getByRole("heading", {
        level: 1,
        name: "J'installe l'ingénierie assistée par agents dans les équipes produit.",
      }),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Avec une qualité outillée et non promise."),
    ).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Me contacter" })).toHaveAttribute(
      "href",
      "/contact",
    );
    expect(document.querySelector("main#contenu")).not.toBeNull();
    // Aucune zone de disponibilite : l'API n'est meme pas interrogee.
    expect(getAvailability).not.toHaveBeenCalled();
    expect(screen.queryByText(/Disponible/)).toBeNull();
  });

  it("falls back to the static hero when the home has no block yet", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ blocks: [] }));
    render(await HomePage());
    expect(screen.getByRole("link", { name: "Me contacter" })).toBeVisible();
  });

  it("uses the SEO title as is, and the description", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ seoTitle: "Titre SEO" }));
    await expect(homeMetadata()).resolves.toEqual({
      title: { absolute: "Titre SEO" },
      description: "Une description.",
      alternates: { canonical: "https://jean-marius.fr/" },
    });
  });

  it("uses the full site title for the home when there is no SEO title, even with the API down", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(homeMetadata()).resolves.toEqual({
      title: {
        absolute:
          "Jean Marius — Architecte et techlead, ingénierie assistée par agents IA",
      },
      alternates: { canonical: "https://jean-marius.fr/" },
    });
  });

  it("passes the availability label to a cta that asks for it", async () => {
    vi.mocked(getPage).mockResolvedValue(
      page({ blocks: [hero({ portrait: null }), cta()] }),
    );
    vi.mocked(getAvailability).mockResolvedValue({
      status: "available",
      effectiveStatus: "available",
      availableFrom: null,
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    });
    render(await HomePage());
    expect(screen.getByText("Disponible")).toBeInTheDocument();
  });

  it("reads the availability for the signature of a hero with a portrait", async () => {
    vi.mocked(getPage).mockResolvedValue(page());
    vi.mocked(getAvailability).mockResolvedValue({
      status: "available",
      effectiveStatus: "available",
      availableFrom: null,
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    });
    render(await HomePage());
    expect(getAvailability).toHaveBeenCalledTimes(1);
    expect(screen.getByText("Disponible")).toBeInTheDocument();
  });

  it("colours the availability dot from the status: green now, amber for a future date", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ blocks: [hero(), cta()] }));
    vi.mocked(getAvailability).mockResolvedValue({
      status: "available",
      effectiveStatus: "available",
      availableFrom: null,
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    });
    render(await HomePage());
    for (const line of screen.getAllByText("Disponible")) {
      expect(line.className).toMatch(/dotOk/);
    }
    cleanup();

    vi.mocked(getAvailability).mockResolvedValue({
      status: "available_from",
      effectiveStatus: "available_from",
      availableFrom: "2999-03-03",
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    });
    render(await HomePage());
    const upcoming = screen.getAllByText(/^Disponible à partir du/);
    expect(upcoming).toHaveLength(2);
    for (const line of upcoming) {
      expect(line.className).toMatch(/dotWarn/);
      expect(line.className).not.toMatch(/dotOk/);
    }
  });

  it("reads the availability for a hero with a portrait that is not the first block", async () => {
    vi.mocked(getPage).mockResolvedValue(
      page({ blocks: [cta({ showAvailability: false }), hero()] }),
    );
    render(await HomePage());
    expect(getAvailability).toHaveBeenCalledTimes(1);
  });

  it("does not read the availability when no block needs it", async () => {
    vi.mocked(getPage).mockResolvedValue(
      page({
        blocks: [hero({ portrait: null }), cta({ showAvailability: false })],
      }),
    );
    render(await HomePage());
    expect(getAvailability).not.toHaveBeenCalled();
  });
});

describe("offre and à propos pages", () => {
  it("à propos embeds the Person and ProfessionalService JSON-LD", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ key: "a-propos" }));
    render(await AboutPage());
    const found = Array.from(
      document.querySelectorAll('script[type="application/ld+json"]'),
    ).map((s) => JSON.parse(s.textContent ?? "")["@type"]);
    expect(found).toEqual(["Person", "ProfessionalService"]);
  });

  it("offre reads the offre page", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ key: "offre", blocks: [] }));
    render(await OfferPage());
    expect(getPage).toHaveBeenCalledWith("offre");
    expect(
      screen.getByRole("heading", { level: 1, name: "Offre" }),
    ).toBeInTheDocument();
  });

  it("à propos reads the a-propos page", async () => {
    vi.mocked(getPage).mockResolvedValue(page({ key: "a-propos" }));
    render(await AboutPage());
    expect(getPage).toHaveBeenCalledWith("a-propos");
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("offre shows unavailable message when API is down", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(OfferPage()).rejects.toThrow();
    render(<SiteError error={new Error("down")} retry={() => {}} />);
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Cette page est momentanément indisponible.",
    );
    expect(document.querySelector("main#contenu")).not.toBeNull();
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("à propos throws when API is down", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(AboutPage()).rejects.toThrow();
  });

  it("metadata fall back to the page labels", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    await expect(offerMetadata()).resolves.toEqual({
      title: "Offre",
      alternates: { canonical: "https://jean-marius.fr/offre" },
    });
    await expect(aboutMetadata()).resolves.toEqual({
      title: "À propos",
      alternates: { canonical: "https://jean-marius.fr/a-propos" },
    });
  });
});
