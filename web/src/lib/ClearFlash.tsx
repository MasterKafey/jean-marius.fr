"use client";

import { useEffect } from "react";

/**
 * Message « flash » porte par un drapeau d'URL (`?cree=1`, `?revision=validee`,
 * `?supprime=1`) : la page serveur l'affiche, puis ce composant retire le
 * drapeau de l'URL sans recharger (`history.replaceState`, integre au routeur
 * Next). Un rechargement ne remontre donc pas le message.
 */
export function ClearFlash({
  params,
}: Readonly<{ params: readonly string[] }>) {
  useEffect(() => {
    const url = new URL(window.location.href);
    const flagged = params.filter((name) => url.searchParams.has(name));
    if (flagged.length === 0) {
      return;
    }
    for (const name of flagged) {
      url.searchParams.delete(name);
    }
    window.history.replaceState(
      null,
      "",
      `${url.pathname}${url.search}${url.hash}`,
    );
  }, [params]);

  return null;
}
