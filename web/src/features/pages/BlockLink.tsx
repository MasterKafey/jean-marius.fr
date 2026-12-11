import type { ReactNode } from "react";
import {
  isExternalUrl,
  safeLinkUrl,
  SITE_HOSTS,
} from "@/features/blog/markdownUrls";

/**
 * Lien saisi dans un bloc. L'API n'accepte que `/…`, `#…`, `https://…` et
 * `mailto:…`, mais la base peut contenir pire : le `href` repasse par
 * `safeLinkUrl`. Un schema refuse (`javascript:`…) donne un `<a>` sans `href`,
 * donc du texte inerte. Un lien externe garde l'onglet courant et ne transmet
 * ni `window.opener` ni le referent.
 */
export function BlockLink({
  href,
  className,
  children,
}: Readonly<{ href: string; className?: string; children: ReactNode }>) {
  const safe = safeLinkUrl(href);
  if (safe === "") {
    return <a className={className}>{children}</a>;
  }
  return (
    <a
      className={className}
      href={safe}
      rel={isExternalUrl(safe, SITE_HOSTS) ? "noopener noreferrer" : undefined}
    >
      {children}
    </a>
  );
}

/** Identifiants derives du bloc : la section porte l'id du bloc, son titre `titre-<id>`. */
export function headingId(blockId: string): string {
  return `titre-${blockId}`;
}
