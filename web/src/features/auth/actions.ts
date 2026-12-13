"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { adminApi, publicApi } from "@/lib/api/client";
import { proxyHeaders } from "@/lib/proxyHeaders";
import {
  clearSessionCookie,
  LOGIN_PATH,
  safeNext,
  SESSION_COOKIE,
  sessionCookieOptions,
} from "./session";

export type LoginState = { error: string | null; email: string };

const GENERIC_ERROR = "Erreur serveur, réessayez.";

/** Ne renvoie jamais le mot de passe : seul l'e-mail est conserve. */
export async function login(
  _prev: LoginState,
  data: FormData,
): Promise<LoginState> {
  const email = String(data.get("email") ?? "");
  const password = String(data.get("password") ?? "");
  const next = data.get("next");

  let result;
  try {
    // L'IP du visiteur, sinon l'API limiterait les tentatives sur celle du front.
    result = await publicApi.POST("/api/auth/login", {
      params: { header: await proxyHeaders() },
      body: { email, password },
    });
  } catch {
    console.error("login: API unreachable");
    return { error: GENERIC_ERROR, email };
  }

  const { data: body, response } = result;
  if (response.status === 401) {
    return { error: "Identifiants invalides.", email };
  }
  if (response.status === 429) {
    return {
      error: "Trop de tentatives. Réessayez dans quelques minutes.",
      email,
    };
  }
  if (!response.ok || body === undefined) {
    return { error: GENERIC_ERROR, email };
  }

  const jar = await cookies();
  jar.set(SESSION_COOKIE, body.token, sessionCookieOptions(body.expiresAt));
  redirect(safeNext(next));
}

export async function logout(): Promise<void> {
  const jar = await cookies();
  const token = jar.get(SESSION_COOKIE)?.value;
  if (token) {
    try {
      await adminApi(token).POST("/api/auth/logout");
    } catch {
      console.error("logout: API unreachable");
    }
  }
  await clearSessionCookie();
  redirect(LOGIN_PATH);
}
