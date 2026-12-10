import "server-only";
import { cookies } from "next/headers";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

export const SESSION_COOKIE = "jm_session";
export const SESSION_PATH = "/admin";
export const LOGIN_PATH = "/admin/login";

export type Role = components["schemas"]["ActorRole"];
export type Session = { token: string; role: Role; email: string };

/** Options du cookie de session : seul le jeton y est stocke. */
export function sessionCookieOptions(expiresAt: string | null) {
  return {
    httpOnly: true,
    secure: process.env.NODE_ENV !== "development",
    sameSite: "lax" as const,
    path: SESSION_PATH,
    // Jeton personnel sans expiration : cookie de session.
    ...(expiresAt === null ? {} : { expires: new Date(expiresAt) }),
  };
}

/** Supprime le cookie de session (meme chemin que celui qui l'a pose). */
export async function clearSessionCookie(): Promise<void> {
  const jar = await cookies();
  jar.delete({ name: SESSION_COOKIE, path: SESSION_PATH });
}

/**
 * Chemin de redirection apres connexion. N'accepte qu'un chemin interne sous
 * `/admin/` : pas de schema, pas de `//`, pas d'antislash, pas de segment `.`
 * ou `..` (meme encode), pas de caractere de controle. Sinon `/admin`.
 */
export function safeNext(next: unknown): string {
  const fallback = "/admin";
  if (typeof next !== "string" || !next.startsWith("/admin/")) {
    return fallback;
  }
  if (next.startsWith("//") || next.includes("\\")) {
    return fallback;
  }
  if (/[\u0000-\u001f\u007f]/.test(next)) {
    return fallback;
  }
  const path = next.split(/[?#]/, 1)[0] ?? "";
  const segments = path.split("/");
  if (segments.some((s) => /^(\.|%2e){1,2}$/i.test(s))) {
    return fallback;
  }
  return next;
}

/**
 * Session courante via `GET /api/admin/me`. Un 401 supprime le cookie (quand le
 * contexte le permet) et renvoie `null`. Toute autre erreur est propagee : une
 * panne de l'API ne doit pas deconnecter silencieusement.
 */
export async function getSession(): Promise<Session | null> {
  const jar = await cookies();
  const token = jar.get(SESSION_COOKIE)?.value;
  if (!token) {
    return null;
  }

  const { data, response } = await adminApi(token).GET("/api/admin/me");
  if (response.status === 401) {
    try {
      await clearSessionCookie();
    } catch {
      // Pendant le rendu d'un Server Component, les cookies sont en lecture
      // seule : le layout redirige vers le login, qui repart d'un cookie neuf.
    }
    return null;
  }
  if (!response.ok || data === undefined) {
    throw new Error(`Session check failed (${response.status}).`);
  }
  return { token, role: data.role, email: data.email };
}
