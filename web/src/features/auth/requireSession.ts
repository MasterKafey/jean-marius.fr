import "server-only";
import { cache } from "react";
import { headers } from "next/headers";
import { redirect, unstable_rethrow } from "next/navigation";
import { getSession, LOGIN_PATH, safeNext, type Session } from "./session";

/** Meme nom que `ADMIN_PATH_HEADER` dans `proxy.ts` (pas d'import : le proxy est un autre bundle). */
const ADMIN_PATH_HEADER = "x-admin-path";

/**
 * Une seule verification (`GET /api/admin/me`) par rendu serveur, meme si le
 * layout et la page appellent tous deux `requireSession`.
 */
const sessionForRequest = cache(() => getSession());

/** URL du login qui ramene a `path` (deja valide par `safeNext`). */
export function loginUrl(path: string | null | undefined): string {
  return `${LOGIN_PATH}?next=${encodeURIComponent(safeNext(path))}`;
}

/** Chemin de la requete admin courante, transmis par `proxy.ts` (ou `null`). */
export async function currentAdminPath(): Promise<string | null> {
  return (await headers()).get(ADMIN_PATH_HEADER);
}

/**
 * Session courante, sinon redirection vers le login avec `next`.
 *
 * Le chemin courant est celui passe en parametre (pages et actions le
 * connaissent : c'est la source fiable), sinon celui que `proxy.ts` transmet
 * dans `x-admin-path` (le layout ne connait pas son URL). Dans tous les cas il
 * passe par `safeNext`, comme au login : jamais de redirection ouverte.
 *
 * Chaque page et chaque Server Action de l'admin l'appellent eux-memes : le
 * layout ne protege pas les actions, qui sont des points d'entree publics.
 */
export async function requireSession(currentPath?: string): Promise<Session> {
  const session = await sessionForRequest();
  if (session !== null) {
    return session;
  }
  redirect(loginUrl(currentPath ?? (await currentAdminPath())));
}

/**
 * `requireSession` pour une Server Action : la redirection vers le login se
 * propage (`unstable_rethrow`), mais une verification impossible (API en
 * panne) renvoie `null` au lieu de jeter vers error.tsx, ce qui effacerait la
 * saisie. L'action repond alors par son message d'erreur generique.
 */
export async function sessionForAction(
  currentPath?: string,
): Promise<Session | null> {
  try {
    return await requireSession(currentPath);
  } catch (error) {
    unstable_rethrow(error);
    console.error("sessionForAction: session check failed");
    return null;
  }
}
