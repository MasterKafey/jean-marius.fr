"use server";

import { redirect } from "next/navigation";
import { FORBIDDEN_MESSAGE, GENERIC_ERROR } from "@/features/articles/messages";
import { loginUrl, sessionForAction } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import { adminApi } from "@/lib/api/client";

export type SettingsState = {
  ok: boolean;
  /** Erreur dans `role="alert"` (403, panne). */
  formError: string | null;
};

const PATH = "/admin/reglages";

/** Enregistre « L'agent peut publier directement » (Jean seulement ; l'API repond 403 sinon). */
export async function saveSettings(
  _prev: SettingsState,
  data: FormData,
): Promise<SettingsState> {
  const session = await sessionForAction(PATH);
  if (session === null) {
    return { ok: false, formError: GENERIC_ERROR };
  }

  let response: Response;
  try {
    ({ response } = await adminApi(session.token).PUT("/api/admin/settings", {
      body: { agentCanPublish: data.get("agentCanPublish") === "on" },
    }));
  } catch {
    console.error("saveSettings: API unreachable");
    return { ok: false, formError: GENERIC_ERROR };
  }

  if (response.ok) {
    return { ok: true, formError: null };
  }
  if (response.status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(PATH));
  }
  if (response.status === 403) {
    return { ok: false, formError: FORBIDDEN_MESSAGE };
  }
  console.error(`saveSettings: unexpected API response (${response.status})`);
  return { ok: false, formError: GENERIC_ERROR };
}
