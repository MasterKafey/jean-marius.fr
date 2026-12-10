import { NextResponse, type NextRequest } from "next/server";

/**
 * Filtre leger : sans cookie de session, `/admin/*` (sauf le login) renvoie vers
 * `/admin/login?next=<chemin>`. La verification reelle du jeton est faite par
 * `(protected)/layout.tsx` via `getSession()`.
 */
export function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  if (pathname === "/admin/login" || request.cookies.has("jm_session")) {
    return NextResponse.next();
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
