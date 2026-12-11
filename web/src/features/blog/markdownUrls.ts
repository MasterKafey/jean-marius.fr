/**
 * Politique d'URL du Markdown. Pur : aucune dependance serveur, partage avec
 * l'apercu de l'admin.
 */

const SCHEME = /^([a-zA-Z][a-zA-Z0-9+.-]*):/;
// Le navigateur ignore les caracteres de controle et espaces au debut et
// tabulations/sauts de ligne partout : `java\tscript:` est un schema. On
// retire un sur-ensemble, c'est plus strict, jamais plus permissif.
const IGNORED_BY_BROWSERS = /[\s\u0000-\u001f\u007f-\u009f]/g;

/** Hotes consideres comme « le site » : leurs liens ne sont pas externes. */
export const SITE_HOSTS = ["jean-marius.fr", "www.jean-marius.fr"] as const;

const LINK_SCHEMES = new Set(["http", "https", "mailto"]);

/** Schema d'une URL telle que l'interpretera un navigateur, ou `null` si relative. */
function schemeOf(url: string): string | null {
  const match = SCHEME.exec(url.replace(IGNORED_BY_BROWSERS, ""));
  return match?.[1]?.toLowerCase() ?? null;
}

/** Lien : http(s), mailto, chemin relatif, ancre. Tout autre schema devient vide. */
export function safeLinkUrl(url: string): string {
  const scheme = schemeOf(url);
  if (scheme === null || LINK_SCHEMES.has(scheme)) {
    return url.trim();
  }
  return "";
}

/** Chemin public d'un media du site : 32 caracteres d'empreinte et extension. */
const SITE_MEDIA = /^\/media\/[a-f0-9]{32}\.(jpg|png|webp)$/;

/**
 * Image : uniquement un media envoye dans l'admin (`/media/<empreinte>.<ext>`).
 * Toute autre URL, `https:` comprise, devient vide : l'image n'est pas rendue.
 */
export function safeImageUrl(url: string): string {
  return SITE_MEDIA.test(url) ? url : "";
}

/** Lien externe : URL absolue http(s) ou `//hote`, vers un autre hote que le site. */
export function isExternalUrl(
  url: string,
  siteHosts: readonly string[],
): boolean {
  // Les navigateurs lisent `\` comme `/` : `/\hote` est un lien //hote.
  const compact = url.replace(IGNORED_BY_BROWSERS, "").replaceAll("\\", "/");
  let absolute: string;
  if (compact.startsWith("//")) {
    absolute = `https:${compact}`;
  } else {
    const scheme = schemeOf(compact);
    if (scheme !== "http" && scheme !== "https") {
      return false;
    }
    absolute = compact;
  }
  try {
    return !siteHosts.includes(new URL(absolute).hostname.toLowerCase());
  } catch {
    return true;
  }
}
