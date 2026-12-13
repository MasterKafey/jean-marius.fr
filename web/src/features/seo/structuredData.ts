import type { ArticleView } from "@/features/blog/getArticle";
import { safeImageUrl } from "@/features/blog/markdownUrls";
import type { CaseStudyView } from "@/features/portfolio/getCaseStudy";
import { LINKEDIN_URL, MALT_URL } from "@/features/site/navigation";
import { lastModified } from "./lastModified";
import { canonical, siteUrl } from "./siteConfig";

const CONTEXT = "https://schema.org";

export function personLd() {
  const sameAs: string[] = [MALT_URL, LINKEDIN_URL].filter(
    (link): link is string => typeof link === "string" && link !== "",
  );
  return {
    "@context": CONTEXT,
    "@type": "Person" as const,
    name: "Jean Marius",
    jobTitle: "Architecte et techlead",
    url: siteUrl(),
    sameAs,
  };
}

export function professionalServiceLd() {
  return {
    "@context": CONTEXT,
    "@type": "ProfessionalService" as const,
    // Entrepreneur individuel : l'entreprise porte son nom (Dyosis n'est pas déclaré).
    name: "Jean Marius",
    founder: personLd(),
    url: siteUrl(),
    areaServed: "FR",
  };
}

export function blogPostingLd(article: ArticleView) {
  const cover = article.cover ? safeImageUrl(article.cover.url) : "";
  return {
    "@context": CONTEXT,
    "@type": "BlogPosting" as const,
    headline: article.title,
    description: article.description,
    datePublished: article.publishedAt,
    dateModified: lastModified(article),
    author: personLd(),
    mainEntityOfPage: canonical(
      `/articles/${encodeURIComponent(article.slug)}`,
    ),
    ...(cover ? { image: canonical(cover) } : {}),
  };
}

export function creativeWorkLd(caseStudy: CaseStudyView) {
  return {
    "@context": CONTEXT,
    "@type": "CreativeWork" as const,
    name: caseStudy.title,
    description: caseStudy.summary,
    datePublished: caseStudy.publishedAt,
    dateModified: lastModified(caseStudy),
    author: personLd(),
    mainEntityOfPage: canonical(
      `/realisations/${encodeURIComponent(caseStudy.slug)}`,
    ),
  };
}
