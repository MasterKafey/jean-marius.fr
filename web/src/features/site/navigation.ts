export type NavItem = { href: string; label: string };

export const PRIMARY_NAV: readonly NavItem[] = [
  { href: "/offre", label: "Offre" },
  { href: "/realisations", label: "Réalisations" },
  { href: "/articles", label: "Articles" },
  { href: "/a-propos", label: "À propos" },
];

export const CONTACT: NavItem = {
  href: "mailto:jean.marius@dyosis.com",
  label: "Contact",
};

export const SOURCE_CODE_URL = "https://github.com/MasterKafey/jean-marius.fr";
export const MALT_URL = "https://www.malt.fr/profile/jeanmarius";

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
