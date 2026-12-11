import "server-only";
import { cache } from "react";
import { publicApi } from "@/lib/api/client";
import { API_READ_TIMEOUT_MS } from "@/lib/api/timeout";
import type { components } from "@/lib/api/schema";
import { NOT_FOUND, readPublic } from "@/features/blog/readPublic";

export type PublicPage = components["schemas"]["PublicPageView"];
export type PublicBlock = components["schemas"]["PublicBlock"];
export type PageKey = PublicPage["key"];
export type BlockOf<T extends PublicBlock["type"]> = Extract<
  PublicBlock,
  { type: T }
>;

function isPage(data: PublicPage): boolean {
  return typeof data.description === "string" && Array.isArray(data.blocks);
}

/**
 * Page fixe publique, meme contrat que `getAvailability` : lue a chaque rendu
 * (`no-store`), abandonnee apres 2 s, `null` (apres un `console.error`) pour
 * tout echec, 404 compris : les cles sont fixes, un 404 est une panne.
 * Memorisee pour la requete : `generateMetadata` et la page ne font qu'un appel.
 */
export const getPage = cache(
  async (key: PageKey): Promise<PublicPage | null> => {
    const page = await readPublic(
      "getPage",
      () =>
        publicApi.GET("/api/pages/{key}", {
          params: { path: { key } },
          cache: "no-store",
          signal: AbortSignal.timeout(API_READ_TIMEOUT_MS),
        }),
      isPage,
    );
    if (page === NOT_FOUND) {
      console.error(`getPage: page ${key} not found`);
      return null;
    }
    return page;
  },
);
