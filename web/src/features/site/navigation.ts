export type NavItem = { href: string; label: string };

export const PRIMARY_NAV: readonly NavItem[] = [
  { href: "/offre", label: "Offre" },
  { href: "/realisations", label: "Réalisations" },
  { href: "/articles", label: "Articles" },
  { href: "/a-propos", label: "À propos" },
];

export const CONTACT: NavItem = { href: "/contact", label: "Contact" };

export const LEGAL_NOTICE: NavItem = {
  href: "/mentions-legales",
  label: "Mentions légales",
};

export const SOURCE_CODE_URL = "https://github.com/MasterKafey/jean-marius.fr";
export const MALT_URL = "https://www.malt.fr/profile/jeanmarius";
/** Profil LinkedIn, que Jean renseignera : `null`, aucun lien n'est affiche. */
export const LINKEDIN_URL: string | null = null;

/**
 * Section courante : le chemin vaut la section ou l'une de ses sous-pages
 * (`/articles/foo` → Articles). L'accueil ne correspond qu'a lui-meme.
 */
export function isCurrentSection(
  pathname: string | null,
  href: string,
): boolean {
  if (pathname === null) {
    return false;
  }
  if (href === "/") {
    return pathname === "/";
  }
  return pathname === href || pathname.startsWith(`${href}/`);
}
