import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { ArticleView } from "@/features/blog/getArticle";
import type { CaseStudyView } from "@/features/portfolio/getCaseStudy";

vi.mock("server-only", () => ({}));

const nav = vi.hoisted(() => ({
  MALT_URL: "https://malt.example/profil",
  LINKEDIN_URL: "https://linkedin.example/in/x" as string | null,
}));
vi.mock("@/features/site/navigation", () => nav);

import {
  blogPostingLd,
  creativeWorkLd,
  personLd,
  professionalServiceLd,
} from "./structuredData";

const article = {
  slug: "mon-article",
  title: "Mon article",
  description: "Une description.",
  cover: { url: "/media/0123456789abcdef0123456789abcdef.png", alt: "alt" },
  publishedAt: "2026-04-18T09:30:00+02:00",
  updatedAt: "2026-04-19T10:00:00+02:00",
} as ArticleView;

const caseStudy = {
  slug: "mon-projet",
  title: "Mon projet",
  summary: "Un résumé.",
  description: "Une description.",
  publishedAt: "2026-04-18T09:30:00+02:00",
  updatedAt: "2026-04-19T10:00:00+02:00",
} as CaseStudyView;

beforeEach(() => {
  vi.stubEnv("SITE_URL", "https://jean-marius.fr");
  nav.LINKEDIN_URL = "https://linkedin.example/in/x";
});
afterEach(() => vi.unstubAllEnvs());

describe("structuredData", () => {
  it("prend publishedAt pour dateModified d'une publication programmée", () => {
    const scheduled = {
      publishedAt: "2026-05-01T08:00:00+02:00",
      updatedAt: "2026-04-19T10:00:00+02:00",
    };
    expect(blogPostingLd({ ...article, ...scheduled }).dateModified).toBe(
      scheduled.publishedAt,
    );
    expect(creativeWorkLd({ ...caseStudy, ...scheduled }).dateModified).toBe(
      scheduled.publishedAt,
    );
  });

  it("décrit la personne", () => {
    expect(personLd()).toMatchObject({
      "@context": "https://schema.org",
      "@type": "Person",
      name: "Jean Marius",
      jobTitle: "Architecte et techlead",
      url: "https://jean-marius.fr",
      sameAs: ["https://malt.example/profil", "https://linkedin.example/in/x"],
    });
  });

  it("retire les liens nuls de sameAs", () => {
    nav.LINKEDIN_URL = null;
    expect(personLd().sameAs).toEqual(["https://malt.example/profil"]);
  });

  it("décrit la société sans adresse", () => {
    const ld = professionalServiceLd();
    expect(ld).toMatchObject({
      "@type": "ProfessionalService",
      name: "Jean Marius",
      url: "https://jean-marius.fr",
      areaServed: "FR",
    });
    expect(ld.founder["@type"]).toBe("Person");
    expect(JSON.stringify(ld)).not.toContain("address");
  });

  it("décrit un article avec sa couverture", () => {
    expect(blogPostingLd(article)).toMatchObject({
      "@type": "BlogPosting",
      headline: "Mon article",
      description: "Une description.",
      datePublished: article.publishedAt,
      dateModified: article.updatedAt,
      mainEntityOfPage: "https://jean-marius.fr/articles/mon-article",
      image:
        "https://jean-marius.fr/media/0123456789abcdef0123456789abcdef.png",
      author: { "@type": "Person", name: "Jean Marius" },
    });
  });

  it("omet l'image sans couverture", () => {
    expect(blogPostingLd({ ...article, cover: null })).not.toHaveProperty(
      "image",
    );
  });

  it("décrit une étude de cas par son résumé", () => {
    expect(creativeWorkLd(caseStudy)).toMatchObject({
      "@type": "CreativeWork",
      name: "Mon projet",
      description: "Un résumé.",
      datePublished: caseStudy.publishedAt,
      dateModified: caseStudy.updatedAt,
      author: { "@type": "Person" },
    });
  });

  it("n'expose jamais d'avis", () => {
    const all = JSON.stringify([
      personLd(),
      professionalServiceLd(),
      blogPostingLd(article),
      creativeWorkLd(caseStudy),
    ]);
    expect(all).not.toMatch(/Review|aggregateRating/);
  });
});
