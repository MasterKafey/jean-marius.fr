import "server-only";
import type { Metadata } from "next";
import { connection } from "next/server";
import type { ReactElement } from "react";
import {
  effectiveAvailabilityStatus,
  formatAvailability,
} from "@/features/availability/formatAvailability";
import { getAvailability } from "@/features/availability/getAvailability";
import {
  pageMetadata as withCanonical,
  SITE_TITLE,
  seoTitleOr,
} from "@/features/seo/siteConfig";
import { BlockList } from "./BlockList";
import type { Availability } from "./blocks/AvailabilityLine";
import { getPage, type PageKey, type PublicPage } from "./getPage";

/** Libelles des pages fixes, titres par defaut et h1 masque sans accroche. */
export const PAGE_LABELS: Record<PageKey, string> = {
  accueil: "Accueil",
  offre: "Offre",
  "a-propos": "À propos",
  realisations: "Réalisations",
  contact: "Contact",
  "mentions-legales": "Mentions légales",
};

/** Chemin public de chaque page fixe (sans barre finale). */
export const PAGE_PATHS: Record<PageKey, string> = {
  accueil: "/",
  offre: "/offre",
  "a-propos": "/a-propos",
  realisations: "/realisations",
  contact: "/contact",
  "mentions-legales": "/mentions-legales",
};

/**
 * Titre `seoTitle` tel quel, sinon le titre du site pour l'accueil et le
 * libelle suivi du nom pour les autres ; description saisie si elle
 * n'est pas vide (sinon celle du site) ; URL canonique de la page. Ne leve
 * jamais a cause de l'API : sans elle, le libelle.
 */
export async function pageMetadata(key: PageKey): Promise<Metadata> {
  await connection();
  const page = await getPage(key);
  const metadata: Metadata = {
    title:
      key === "accueil" && !page?.seoTitle
        ? { absolute: SITE_TITLE }
        : seoTitleOr(page?.seoTitle, PAGE_LABELS[key]),
  };
  if (page?.description) {
    metadata.description = page.description;
  }
  return withCanonical(PAGE_PATHS[key], metadata);
}

/**
 * Page lue a la requete, jamais figee au build. Sans API, leve une erreur :
 * `(site)/error.tsx` affiche « Cette page est momentanément indisponible. ».
 */
export async function requirePage(key: PageKey): Promise<PublicPage> {
  await connection();
  const page = await getPage(key);
  if (page === null) {
    throw new Error(`Page ${key} unavailable: the API did not answer.`);
  }
  return page;
}

/**
 * Disponibilite (libelle et statut effectif, au meme instant), lue seulement
 * si un bloc l'affiche : la signature d'une accroche (elle n'existe qu'avec
 * un portrait) ou un appel a l'action qui le demande.
 */
export async function availabilityFor(
  page: PublicPage,
): Promise<Availability | null> {
  const wanted = page.blocks.some(
    (block) =>
      (block.type === "hero" && block.portrait !== null) ||
      (block.type === "cta" && block.showAvailability),
  );
  if (!wanted) {
    return null;
  }
  const availability = await getAvailability();
  if (availability === null) {
    return null;
  }
  const now = new Date();
  return {
    label: formatAvailability(availability, now),
    status: effectiveAvailabilityStatus(availability, now),
  };
}

/** Contenu principal d'une page en blocs, cible du lien d'evitement. */
export async function renderBlockPage(
  key: PageKey,
  page: PublicPage,
): Promise<ReactElement> {
  const availability = await availabilityFor(page);
  return (
    <main id="contenu">
      <BlockList
        blocks={page.blocks}
        label={PAGE_LABELS[key]}
        availability={availability}
      />
    </main>
  );
}
