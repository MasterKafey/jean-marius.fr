/**
 * Relais des images de couverture : `GET /media/<fichier>` lit l'image sur
 * l'API (`/api/media/<fichier>`) et la renvoie au navigateur avec ses
 * en-tetes de cache. L'API n'est jamais exposee directement.
 */

/** Meme forme que l'API : 32 caracteres hexadecimaux et une extension d'image. */
const FILE_PATTERN = /^[a-f0-9]{32}\.(jpg|png|webp)$/;

/** Une API lente ne doit pas garder la connexion du navigateur ouverte. */
const UPSTREAM_TIMEOUT_MS = 5000;

/** Seuls ces en-tetes de l'API sont transmis (pas de cookie, pas de details serveur). */
const PASSED_HEADERS = [
  "Content-Type",
  "Cache-Control",
  "ETag",
  "Last-Modified",
  "X-Content-Type-Options",
  "Content-Security-Policy",
];

function failure(status: 404 | 502): Response {
  return new Response(null, {
    status,
    headers: { "Cache-Control": "no-store" },
  });
}

export async function GET(
  request: Request,
  { params }: { params: Promise<{ file: string }> },
): Promise<Response> {
  const { file } = await params;
  if (!FILE_PATTERN.test(file)) {
    return failure(404);
  }

  const baseUrl = process.env.API_INTERNAL_URL;
  if (!baseUrl) {
    console.error("media relay: API_INTERNAL_URL is not set");
    return failure(502);
  }

  const headers = new Headers();
  const ifNoneMatch = request.headers.get("If-None-Match");
  if (ifNoneMatch !== null) {
    headers.set("If-None-Match", ifNoneMatch);
  }

  // Delai sur l'arrivee des en-tetes seulement : une fois la reponse commencee, un
  // client lent doit pouvoir lire toute l'image (AbortSignal.timeout couperait le corps).
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), UPSTREAM_TIMEOUT_MS);
  let upstream: Response;
  try {
    upstream = await fetch(`${baseUrl}/api/media/${file}`, {
      headers,
      cache: "no-store",
      signal: controller.signal,
    });
  } catch (cause) {
    console.error("media relay: API unreachable", cause);
    return failure(502);
  } finally {
    clearTimeout(timer);
  }

  if (upstream.status === 404) {
    await upstream.body?.cancel();
    return failure(404);
  }
  if (upstream.status !== 200 && upstream.status !== 304) {
    console.error(`media relay: unexpected API response (${upstream.status})`);
    await upstream.body?.cancel();
    return failure(502);
  }

  const passed = new Headers();
  for (const name of PASSED_HEADERS) {
    const value = upstream.headers.get(name);
    if (value !== null) {
      passed.set(name, value);
    }
  }
  return new Response(upstream.status === 304 ? null : upstream.body, {
    status: upstream.status,
    headers: passed,
  });
}
