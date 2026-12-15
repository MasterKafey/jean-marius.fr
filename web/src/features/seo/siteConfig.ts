import type { Metadata } from "next";

const DEV_SITE_URL = "http://localhost:3000";

/**
 * Origine publique du site, sans barre finale. Lue a chaque appel (jamais
 * figee au build : l'image est construite une fois pour tous les
 * environnements). En production, une valeur absente ou invalide leve une
 * erreur ; ailleurs, repli sur le serveur de developpement.
 */
export function siteUrl(): string {
  const raw = process.env.SITE_URL;
  if (!raw) {
    if (process.env.NODE_ENV === "production") {
      throw new Error(
        "SITE_URL is not set: expected the public origin, e.g. https://jean-marius.fr.",
      );
    }
    return DEV_SITE_URL;
  }
  let url: URL;
  try {
    url = new URL(raw);
  } catch {
    throw new Error(`SITE_URL is not a valid URL: ${raw}`);
  }
  if (url.protocol !== "https:" && url.protocol !== "http:") {
    throw new Error(`SITE_URL must be an http(s) URL: ${raw}`);
  }
  return url.origin;
}

/** Les moteurs ne sont invites que si `SITE_INDEXABLE` vaut exactement `true`. */
export function isIndexable(): boolean {
  return process.env.SITE_INDEXABLE === "true";
}

/** URL absolue d'un chemin du site : sans barre finale, sauf pour `/`. */
export function canonical(path: string): string {
  const trimmed = path.replace(/\/+$/, "");
  return `${siteUrl()}${trimmed === "" ? "/" : trimmed}`;
}

/** Titre de l'accueil, et des pages qui n'en donnent pas. */
export const SITE_TITLE =
  "Jean Marius — Architecte et techlead, ingénierie assistée par agents IA";

/** Les autres titres sont suivis du nom : « Contact — Jean Marius ». */
export const TITLE_TEMPLATE = "%s — Jean Marius";

/**
 * Un titre SEO saisi dans l'admin est complet : il est repris tel quel, sans le
 * nom. Sinon, le libelle passe par le modele du site.
 */
export function seoTitleOr(
  seoTitle: string | null | undefined,
  label: string,
): NonNullable<Metadata["title"]> {
  return seoTitle ? { absolute: seoTitle } : label;
}

/** Ajoute `alternates.canonical` aux metadonnees d'une page. */
export function pageMetadata(path: string, meta: Metadata): Metadata {
  return {
    ...meta,
    alternates: { ...meta.alternates, canonical: canonical(path) },
  };
}
