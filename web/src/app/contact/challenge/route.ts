import { publicApi } from "@/lib/api/client";
import { proxyHeaders } from "@/features/contact/proxyHeaders";

/**
 * Relais du defi ALTCHA : `GET /contact/challenge` demande un defi a l'API
 * (`/api/contact/challenge`) pour le widget du formulaire de contact. L'API
 * n'est jamais exposee directement. L'IP du visiteur est transmise avec le
 * secret partage, comme pour l'envoi : chaque visiteur a son propre quota.
 */

/** Une API lente ne doit pas garder le widget en attente. */
const UPSTREAM_TIMEOUT_MS = 5000;

const NO_STORE = { "Cache-Control": "no-store" };

function unavailable(): Response {
  return new Response(null, { status: 503, headers: NO_STORE });
}

export async function GET(): Promise<Response> {
  let result;
  try {
    result = await publicApi.GET("/api/contact/challenge", {
      params: { header: await proxyHeaders() },
      cache: "no-store",
      signal: AbortSignal.timeout(UPSTREAM_TIMEOUT_MS),
    });
  } catch (cause) {
    console.error("contact challenge relay: API unreachable", cause);
    return unavailable();
  }

  const { status, headers } = result.response;
  if (status === 200) {
    return Response.json(result.data, { headers: NO_STORE });
  }
  if (status === 429) {
    const retryAfter = headers.get("Retry-After");
    return Response.json(result.error, {
      status: 429,
      headers: {
        ...NO_STORE,
        ...(retryAfter === null ? {} : { "Retry-After": retryAfter }),
      },
    });
  }
  console.error(`contact challenge relay: unexpected API response (${status})`);
  return unavailable();
}
