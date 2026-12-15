import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { connection } from "next/server";
import { cache } from "react";
import { BlockLink } from "@/features/pages/BlockLink";
import { Figures } from "@/features/pages/Figures";
import { formatLongDate } from "@/features/pages/formatFigure";
import { Markdown } from "@/features/blog/Markdown";
import { JsonLd } from "@/features/seo/JsonLd";
import { creativeWorkLd } from "@/features/seo/structuredData";
import { pageMetadata, seoTitleOr } from "@/features/seo/siteConfig";
import { getCaseStudy } from "@/features/portfolio/getCaseStudy";
import { safeImageUrl } from "@/features/blog/markdownUrls";
import p from "@/features/site/page.module.css";
import styles from "./page.module.css";

type Props = Readonly<{ params: Promise<{ slug: string }> }>;

// Dedoublonne la lecture entre generateMetadata et la page.
const loadCaseStudy = cache(getCaseStudy);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  await connection();
  const { slug } = await params;
  const caseStudy = await loadCaseStudy(slug);
  if (caseStudy === null || caseStudy === "not_found") {
    return { title: "Réalisations" };
  }
  // Le slug courant, meme si la requete utilisait un ancien slug.
  return pageMetadata(`/realisations/${encodeURIComponent(caseStudy.slug)}`, {
    title: seoTitleOr(caseStudy.seoTitle, caseStudy.title),
    description: caseStudy.description,
  });
}

export default async function CaseStudyPage({ params }: Props) {
  await connection();
  const { slug } = await params;
  const caseStudy = await loadCaseStudy(slug);

  if (caseStudy === "not_found") {
    notFound();
  }
  if (caseStudy === null) {
    // Meme principe que les articles : lever l'erreur laisse `(site)/error.tsx`
    // s'afficher. Pas de `loading.tsx` ni de Suspense au-dessus de cette page.
    throw new Error("Case studies API unavailable");
  }
  if (slug !== caseStudy.slug) {
    permanentRedirect(`/realisations/${encodeURIComponent(caseStudy.slug)}`);
  }

  // Seules les images du site sont rendues, quoi que la base contienne.
  const cover = caseStudy.cover ? safeImageUrl(caseStudy.cover.url) : "";
  const meta = [caseStudy.client, caseStudy.period, caseStudy.role]
    .filter(Boolean)
    .join(" · ");
  // Les dates ISO se comparent comme du texte : la plus ancienne en premier.
  const oldest = caseStudy.figures
    .map((figure) => figure.asOf)
    .sort()
    .at(0);

  return (
    <main id="contenu" className={p.main}>
      <JsonLd data={creativeWorkLd(caseStudy)} />
      <article className={p.article}>
        <header className={p.header}>
          {meta ? <p className={p.meta}>{meta}</p> : null}
          <h1 className={`${p.title} ${p.titleWide}`}>{caseStudy.title}</h1>
          <p className={p.lead}>{caseStudy.summary}</p>
          {cover ? (
            // eslint-disable-next-line @next/next/no-img-element -- relais /media deja optimise
            <img className={p.cover} src={cover} alt={caseStudy.cover?.alt} />
          ) : null}
        </header>

        {caseStudy.figures.length > 0 ? (
          <section className={p.section} aria-labelledby="chiffres">
            <h2 id="chiffres" className={p.sectionTitle}>
              Chiffres clés
            </h2>
            <Figures figures={caseStudy.figures} withSources />
            {oldest ? (
              <p className={styles.asOf}>
                Chiffres au {formatLongDate(oldest)}.
              </p>
            ) : null}
          </section>
        ) : null}

        <div className={p.section}>
          <Markdown source={caseStudy.body} />
        </div>

        {caseStudy.stack.length > 0 ? (
          <section className={p.section} aria-labelledby="stack">
            <h2 id="stack" className={p.sectionTitle}>
              Technologies
            </h2>
            <ul className={styles.stack}>
              {caseStudy.stack.map((item, index) => (
                <li key={index}>{item}</li>
              ))}
            </ul>
          </section>
        ) : null}

        {caseStudy.links.length > 0 ? (
          <ul className={styles.links}>
            {caseStudy.links.map((link, index) => (
              <li key={index}>
                <BlockLink href={link.href} className={p.link}>
                  {link.label}
                  <span aria-hidden="true">&nbsp;→</span>
                </BlockLink>
              </li>
            ))}
          </ul>
        ) : null}
      </article>
    </main>
  );
}
