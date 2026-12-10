import { NextResponse, type NextRequest } from "next/server";

/** En-tete transmis au serveur : chemin demande, pour `requireSession()`. */
export const ADMIN_PATH_HEADER = "x-admin-path";

/**
 * Filtre leger : sans cookie de session, `/admin/*` (sauf le login) renvoie vers
 * `/admin/login?next=<chemin>`. La verification reelle du jeton est faite par
 * `requireSession()` dans le layout, chaque page et chaque Server Action.
 *
 * Avec un cookie, le chemin demande est transmis au serveur dans `x-admin-path`
 * (toujours reecrit : une valeur envoyee par le client est ignoree), pour que
 * `requireSession()` renvoie au bon endroit apres la connexion.
 */
export function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  if (pathname === "/admin/login") {
    return NextResponse.next();
  }
  if (request.cookies.has("jm_session")) {
    const forwarded = new Headers(request.headers);
    forwarded.set(ADMIN_PATH_HEADER, `${pathname}${search}`);
    return NextResponse.next({ request: { headers: forwarded } });
  }

  const url = request.nextUrl.clone();
  url.pathname = "/admin/login";
  url.search = "";
  url.searchParams.set("next", `${pathname}${search}`);
  return NextResponse.redirect(url);
}

export const config = {
  matcher: ["/admin", "/admin/:path*"],
};
