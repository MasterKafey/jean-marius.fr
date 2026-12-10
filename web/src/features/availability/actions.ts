"use server";

import { redirect } from "next/navigation";
import { loginUrl, sessionForAction } from "@/features/auth/requireSession";
import { clearSessionCookie } from "@/features/auth/session";
import { adminApi } from "@/lib/api/client";
import type { components } from "@/lib/api/schema";

const FIELDS = ["status", "availableFrom", "message"] as const;
type Field = (typeof FIELDS)[number];

function isField(value: string): value is Field {
  return (FIELDS as readonly string[]).includes(value);
}

export type FormState = {
  ok: boolean;
  errors: Partial<Record<Field, string>>;
  /** Erreur non rattachee a un champ (panne reseau ou 5xx). */
  formError?: string;
};

const GENERIC_ERROR = "Erreur serveur, réessayez.";
const PATH = "/admin/disponibilite";

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

export async function saveAvailability(
  _prev: FormState,
  data: FormData,
): Promise<FormState> {
  const session = await sessionForAction(PATH);
  if (session === null) {
    return { ok: false, errors: {}, formError: GENERIC_ERROR };
  }
  const { token } = session;

  const status = text(
    data,
    "status",
  ) as components["schemas"]["AvailabilityStatus"];
  const date = text(data, "availableFrom");
  const message = text(data, "message");

  let result;
  try {
    result = await adminApi(token).PUT("/api/admin/availability", {
      body: {
        status,
        // Jamais "" : la date n'a de sens que pour `available_from`.
        availableFrom: status === "available_from" && date !== "" ? date : null,
        // Trim uniquement pour le test de vacuite ; l'API valide le reste.
        message: message.trim() === "" ? null : message,
      },
    });
  } catch {
    console.error("saveAvailability: API unreachable");
    return { ok: false, errors: {}, formError: GENERIC_ERROR };
  }

  const { data: saved, error, response } = result;
  if (response.status === 401) {
    await clearSessionCookie();
    redirect(loginUrl(PATH));
  }
  if (response.status === 422) {
    const violations =
      (error as components["schemas"]["Violations"] | undefined)?.violations ??
      [];
    const errors: FormState["errors"] = {};
    for (const violation of violations) {
      // `field` est une chaine libre dans le contrat : on ne garde que les
      // champs du formulaire.
      if (isField(violation.field)) {
        errors[violation.field] ??= violation.message;
      }
    }
    return { ok: false, errors };
  }
  if (!response.ok || saved === undefined) {
    console.error(
      `saveAvailability: unexpected API response (${response.status})`,
    );
    return { ok: false, errors: {}, formError: GENERIC_ERROR };
  }

  // Aucun cache a invalider : la page publique relit l'API a chaque rendu
  // (`cache: "no-store"` dans `getAvailability`).
  return { ok: true, errors: {} };
}
