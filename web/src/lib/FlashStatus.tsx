"use client";

import { useMounted } from "./useMounted";
import { ClearFlash } from "./ClearFlash";

/**
 * Message apres redirection, annonce poliment : la region `role="status"` est
 * rendue vide par le serveur et remplie apres l'hydratation (un texte deja
 * present au chargement n'est pas annonce). Le drapeau d'URL est ensuite
 * efface, si bien qu'un rechargement ne remontre pas le message.
 */
export function FlashStatus({
  message,
  params,
  className,
}: Readonly<{
  message: string | null;
  params: readonly string[];
  className?: string;
}>) {
  const mounted = useMounted();
  return (
    <>
      <p role="status" aria-live="polite" className={className}>
        {mounted ? message : null}
      </p>
      <ClearFlash params={params} />
    </>
  );
}
