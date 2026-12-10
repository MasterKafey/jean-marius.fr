/**
 * Politique d'URL du Markdown. Pur : aucune dependance serveur, partage avec
 * l'apercu de l'admin.
 */

const SCHEME = /^([a-zA-Z][a-zA-Z0-9+.-]*):/;
// Le navigateur ignore les caracteres de controle et espaces au debut et
// tabulations/sauts de ligne partout : `java\tscript:` est un schema. On
// retire un sur-ensemble, c'est plus strict, jamais plus permissif.
const IGNORED_BY_BROWSERS = /[\s\u0000-\u001f\u007f-\u009f]/g;
const CONTROL_OR_SPACE = /[\s\u0000-\u001f\u007f-\u009f]/;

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

/** Image : https uniquement, ou chemin `/media/...` du meme site. */
export function safeImageUrl(url: string): string {
  const trimmed = url.trim();
  if (CONTROL_OR_SPACE.test(trimmed)) {
    return "";
  }
  if (schemeOf(trimmed) === "https" || trimmed.startsWith("/media/")) {
    return trimmed;
  }
  return "";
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
