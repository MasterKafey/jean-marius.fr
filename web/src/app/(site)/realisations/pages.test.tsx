// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { getAvailability } from "@/features/availability/getAvailability";
import { getPage } from "@/features/pages/getPage";
import { hero, richText } from "@/features/pages/fixtures";
import { getCaseStudies } from "@/features/portfolio/getCaseStudies";
import { getCaseStudy } from "@/features/portfolio/getCaseStudy";
import CaseStudyPage, {
  generateMetadata as detailMetadata,
} from "./[slug]/page";
import RealisationsPage from "./page";

vi.mock("next/server", () => ({ connection: vi.fn(async () => {}) }));
vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
  permanentRedirect: vi.fn((url: string) => {
    throw new Error(`NEXT_REDIRECT:${url}`);
  }),
}));
vi.mock("@/features/pages/getPage", () => ({ getPage: vi.fn() }));
vi.mock("@/features/availability/getAvailability", () => ({
  getAvailability: vi.fn(async () => null),
}));
vi.mock("@/features/portfolio/getCaseStudies", () => ({
  getCaseStudies: vi.fn(),
}));
vi.mock("@/features/portfolio/getCaseStudy", () => ({ getCaseStudy: vi.fn() }));

const summary = {
  slug: "plateforme-archilan",
  title: "Plateforme ArchiLAN",
  summary: "Une plateforme complète.",
  client: "ArchiLAN",
  period: "2024 – 2026",
  role: "Architecte",
  stack: ["PHP", "Next.js"],
  cover: null,
  publishedAt: "2026-12-10T09:30:00+01:00",
  updatedAt: "2026-12-11T10:00:00+01:00",
};
const detail = {
  ...summary,
  seoTitle: null,
  description: "Description SEO.",
  body: "## Contexte\n\nTexte du corps.",
  figures: [
    {
      value: 86.8,
      unit: "%",
      approximate: false,
      label: "Couverture",
      asOf: "2026-11-30",
      sourceUrl: "https://example.com/rapport",
    },
    {
      value: 1142,
      unit: null,
      approximate: false,
      label: "Tests",
      asOf: "2025-06-30",
      sourceUrl: null,
    },
  ],
  links: [{ label: "Voir le code", href: "https://example.com/code" }],
};

const pageOf = (blocks: unknown[]) => ({
  key: "realisations",
  seoTitle: null,
  description: "",
  blocks,
});

beforeEach(() => {
  vi.stubEnv("SITE_URL", "https://jean-marius.fr");
  vi.spyOn(console, "error").mockImplementation(() => {});
});
afterEach(cleanup);

describe("realisations list page", () => {
  it("list renders intro blocks then cards", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([hero()]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([summary]);
    render(await RealisationsPage());
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
    const card = screen.getByRole("article");
    expect(
      within(card).getByRole("link", { name: "Plateforme ArchiLAN" }),
    ).toHaveAttribute("href", "/realisations/plateforme-archilan");
    expect(within(card).getAllByRole("link")).toHaveLength(1);
    expect(within(card).getByText("ArchiLAN · 2024 – 2026")).toBeVisible();
    expect(within(card).getByText("Une plateforme complète.")).toBeVisible();
    expect(within(card).getAllByRole("listitem")).toHaveLength(2);
  });

  it("reads the case studies and the availability in parallel", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([hero()]) as never);
    let releaseCaseStudies: (value: (typeof summary)[]) => void = () => {};
    vi.mocked(getCaseStudies).mockReturnValue(
      new Promise((resolve) => {
        releaseCaseStudies = resolve;
      }) as never,
    );
    const rendering = RealisationsPage();
    // Etudes de cas encore attendues : la disponibilite est deja demandee.
    await vi.waitFor(() => expect(getAvailability).toHaveBeenCalledTimes(1));
    releaseCaseStudies([summary]);
    render(await rendering);
    expect(
      screen.getByRole("link", { name: /Plateforme ArchiLAN/ }),
    ).toBeVisible();
  });

  it("shows the availability in the signature of a hero with a portrait", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([hero()]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([summary]);
    vi.mocked(getAvailability).mockResolvedValue({
      status: "available",
      effectiveStatus: "available",
      availableFrom: null,
      message: null,
      updatedAt: "2026-12-10T10:00:00+00:00",
    });
    render(await RealisationsPage());
    expect(getAvailability).toHaveBeenCalledTimes(1);
    expect(screen.getByText("Disponible")).toBeInTheDocument();
  });

  it("cards render only covers served by the site", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([hero()]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([
      { ...summary, cover: { url: "javascript:alert(1)", alt: "Piège" } },
    ]);
    render(await RealisationsPage());
    expect(screen.queryByRole("img", { name: "Piège" })).toBeNull();
  });

  it("adds a visible h1 when the page has no blocks", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([summary]);
    render(await RealisationsPage());
    expect(
      screen.getByRole("heading", { level: 1, name: "Réalisations" }),
    ).toBeInTheDocument();
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("keeps a single h1 when the intro blocks have no hero", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([richText()]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([summary]);
    render(await RealisationsPage());
    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
  });

  it("empty list shows the coming soon message", async () => {
    vi.mocked(getPage).mockResolvedValue(pageOf([hero()]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue([]);
    render(await RealisationsPage());
    expect(
      screen.getByText("Les études de cas arrivent bientôt."),
    ).toBeInTheDocument();
  });

  it("throws when the API is down", async () => {
    vi.mocked(getPage).mockResolvedValue(null);
    vi.mocked(getCaseStudies).mockResolvedValue([summary]);
    await expect(RealisationsPage()).rejects.toThrow();
    vi.mocked(getPage).mockResolvedValue(pageOf([]) as never);
    vi.mocked(getCaseStudies).mockResolvedValue(null);
    await expect(RealisationsPage()).rejects.toThrow();
  });
});

const props = (slug: string) => ({ params: Promise.resolve({ slug }) });

describe("case study detail page", () => {
  it("embeds a CreativeWork JSON-LD", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue(detail);
    render(await CaseStudyPage(props("plateforme-archilan")));
    const scripts = document.querySelectorAll(
      'script[type="application/ld+json"]',
    );
    expect(scripts).toHaveLength(1);
    expect(JSON.parse(scripts[0]?.textContent ?? "")["@type"]).toBe(
      "CreativeWork",
    );
  });

  it("renders the title, meta line, figures, body, stack and links", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue(detail);
    render(await CaseStudyPage(props("plateforme-archilan")));
    expect(
      screen.getByRole("heading", { level: 1, name: "Plateforme ArchiLAN" }),
    ).toBeInTheDocument();
    expect(
      screen.getByText("ArchiLAN · 2024 – 2026 · Architecte"),
    ).toBeInTheDocument();
    expect(screen.getByText("Chiffres au 30 juin 2025.")).toBeInTheDocument();
    // Nombre et unite dans deux boites : le texte de la valeur reste entier.
    expect(
      screen
        .getAllByRole("definition")
        .map((d) => d.textContent?.replace(/\s/g, " ")),
    ).toContain("86,8 %");
    expect(
      screen.getByRole("heading", { level: 2, name: "Contexte" }),
    ).toBeInTheDocument();
    expect(screen.getByText("Next.js").closest("ul")).not.toBeNull();
    expect(screen.getByRole("link", { name: /Voir le code/ })).toHaveAttribute(
      "href",
      "https://example.com/code",
    );
  });

  it("figure source links open safely", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue(detail);
    render(await CaseStudyPage(props("plateforme-archilan")));
    const sources = screen.getAllByRole("link", { name: /Source/ });
    expect(sources).toHaveLength(1);
    expect(sources[0]).toHaveAttribute("href", "https://example.com/rapport");
    expect(sources[0]).toHaveAttribute("rel", "noopener noreferrer");
  });

  it("drops javascript: figure sources and case study links", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue({
      ...detail,
      figures: [{ ...detail.figures[0]!, sourceUrl: "javascript:alert(1)" }],
      links: [{ label: "Piège", href: "javascript:alert(1)" }],
    });
    const { container } = render(
      await CaseStudyPage(props("plateforme-archilan")),
    );
    expect(container.querySelector('[href^="javascript"]')).toBeNull();
    expect(screen.queryByRole("link", { name: /Source/ })).toBeNull();
    expect(screen.queryByRole("link", { name: /Piège/ })).toBeNull();
    expect(screen.getByText("Piège")).toBeInTheDocument();
  });

  it("renders only covers served by the site", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue({
      ...detail,
      cover: { url: "javascript:alert(1)", alt: "Piège" },
    });
    render(await CaseStudyPage(props("plateforme-archilan")));
    expect(screen.queryByRole("img", { name: "Piège" })).toBeNull();

    cleanup();
    const own = "/media/0123456789abcdef0123456789abcdef.png";
    vi.mocked(getCaseStudy).mockResolvedValue({
      ...detail,
      cover: { url: own, alt: "Schéma" },
    });
    render(await CaseStudyPage(props("plateforme-archilan")));
    expect(screen.getByRole("img", { name: "Schéma" })).toHaveAttribute(
      "src",
      own,
    );
  });

  it("detail redirects permanently from former slug", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue(detail);
    await expect(CaseStudyPage(props("ancien-slug"))).rejects.toThrow(
      "NEXT_REDIRECT:/realisations/plateforme-archilan",
    );
  });

  it("detail 404 for missing", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue("not_found");
    await expect(CaseStudyPage(props("absent"))).rejects.toThrow(
      "NEXT_NOT_FOUND",
    );
  });

  it("throws when the API is down", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue(null);
    await expect(CaseStudyPage(props("x"))).rejects.toThrow();
  });

  it("metadata uses the seoTitle as is, else the title, and the description", async () => {
    vi.mocked(getCaseStudy).mockResolvedValue({
      ...detail,
      slug: "x",
    });
    await expect(detailMetadata(props("ancien-slug"))).resolves.toEqual({
      title: "Plateforme ArchiLAN",
      description: "Description SEO.",
      // Le slug courant, pas celui de la requete.
      alternates: { canonical: "https://jean-marius.fr/realisations/x" },
    });
    vi.mocked(getCaseStudy).mockResolvedValue({ ...detail, seoTitle: "SEO" });
    await expect(detailMetadata(props("x"))).resolves.toMatchObject({
      title: { absolute: "SEO" },
    });
    vi.mocked(getCaseStudy).mockResolvedValue("not_found");
    await expect(detailMetadata(props("x"))).resolves.toEqual({
      title: "Réalisations",
    });
  });
});
