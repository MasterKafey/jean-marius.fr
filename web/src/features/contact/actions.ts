"use server";

import { publicApi } from "@/lib/api/client";
import { proxyHeaders } from "@/lib/proxyHeaders";
import {
  getFormToken,
  isStaleToken,
  waitUntilTokenIsOldEnough,
} from "./formToken";
import {
  CONTACT_FIELDS,
  CONTACT_FIX_FIELDS_MESSAGE,
  CONTACT_RATE_LIMITED_MESSAGE,
  CONTACT_STALE_TOKEN_MESSAGE,
  CONTACT_UNAVAILABLE_MESSAGE,
  INITIAL_CONTACT_STATE,
  type ContactField,
  type ContactState,
  type ContactValues,
} from "./messages";

/** L'API enregistre puis envoie l'e-mail avant de repondre : plus qu'une lecture. */
const SUBMIT_TIMEOUT_MS = 10_000;

function text(data: FormData, key: string): string {
  const value = data.get(key);
  return typeof value === "string" ? value : "";
}

function isContactField(field: unknown): field is ContactField {
  return (CONTACT_FIELDS as readonly unknown[]).includes(field);
}

/**
 * Echec : saisie rendue, et le jeton a reutiliser. Celui de l'envoi est
 * toujours renvoye, sinon le formulaire reprendrait le jeton du rendu, peut-etre
 * expire et deja remplace (boucle « page restee ouverte longtemps »).
 */
function failed(
  values: ContactValues,
  token: string,
  formError: string,
  errors: ContactState["errors"] = {},
): ContactState {
  return { status: "failed", values, errors, formError, token };
}

/** Violations d'un 422 rangees sous leur champ (chemins nus de l'API). */
function fieldErrors(error: unknown): ContactState["errors"] {
  const list = (error as { violations?: unknown } | undefined)?.violations;
  const errors: ContactState["errors"] = {};
  if (!Array.isArray(list)) {
    return errors;
  }
  for (const violation of list as { field?: unknown; message?: unknown }[]) {
    if (
      isContactField(violation.field) &&
      typeof violation.message === "string"
    ) {
      errors[violation.field] ??= violation.message;
    }
  }
  return errors;
}

function rateLimitMessage(error: unknown): string {
  const message = (error as { message?: unknown } | undefined)?.message;
  return typeof message === "string" && message !== ""
    ? message
    : CONTACT_RATE_LIMITED_MESSAGE;
}

/**
 * Envoie le message du visiteur a l'API. Apres un 202 (reçu, ou ecarte sans
 * le dire par le champ piege ou le jeton), la confirmation, sans rien garder
 * de la saisie ; apres tout echec, la saisie revient intacte avec l'erreur.
 * Les journaux ne contiennent jamais de donnee personnelle.
 */
export async function submitContact(
  _prev: ContactState,
  data: FormData,
): Promise<ContactState> {
  const values: ContactValues = {
    name: text(data, "name"),
    email: text(data, "email"),
    subject: text(data, "subject"),
    message: text(data, "message"),
  };

  // Jeton trop vieux (onglet reste ouvert) ou illisible : l'API ecarterait
  // l'envoi en repondant 202. On ne l'envoie pas ; nouveau jeton, saisie
  // rendue, et le visiteur relit puis renvoie.
  const token = text(data, "token");
  if (isStaleToken(token)) {
    const fresh = await getFormToken();
    if (fresh === null) {
      // Formulaire « momentanément indisponible », saisie gardee.
      return {
        status: "failed",
        values,
        errors: {},
        formError: null,
        token: null,
      };
    }
    // Un renvoi immediat avec ce jeton, plus jeune que le delai anti-robot,
    // serait ecarte en 202 : on rend la main une fois le jeton assez vieux.
    await waitUntilTokenIsOldEnough(fresh);
    return failed(values, fresh, CONTACT_STALE_TOKEN_MESSAGE);
  }

  // Preuve de travail du widget ALTCHA, absente sans JavaScript ou si le
  // calcul n'a pas abouti : l'API met alors le message en quarantaine.
  const altcha = text(data, "altcha");

  let result;
  try {
    result = await publicApi.POST("/api/contact", {
      params: { header: await proxyHeaders() },
      body: {
        ...values,
        website: text(data, "website"),
        token,
        ...(altcha === "" ? {} : { altcha }),
      },
      cache: "no-store",
      signal: AbortSignal.timeout(SUBMIT_TIMEOUT_MS),
    });
  } catch {
    console.error("submitContact: API unreachable");
    return failed(values, token, CONTACT_UNAVAILABLE_MESSAGE);
  }

  const { status } = result.response;
  if (status === 202) {
    return { ...INITIAL_CONTACT_STATE, status: "sent" };
  }
  if (status === 422) {
    const errors = fieldErrors(result.error);
    if (Object.keys(errors).length > 0) {
      return failed(values, token, CONTACT_FIX_FIELDS_MESSAGE, errors);
    }
  }
  if (status === 429) {
    return failed(values, token, rateLimitMessage(result.error));
  }
  console.error(`submitContact: unexpected API response (${status})`);
  return failed(values, token, CONTACT_UNAVAILABLE_MESSAGE);
}
