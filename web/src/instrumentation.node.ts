import { siteUrl } from "@/features/seo/siteConfig";

/**
 * Refuse de demarrer en production sans `SITE_URL` valide : de mauvaises URL
 * canoniques coutent plus cher qu'un deploiement qui echoue.
 */
export function assertSiteUrl(): void {
  try {
    siteUrl();
  } catch (error) {
    const detail = error instanceof Error ? error.message : String(error);
    const message = `Démarrage refusé : SITE_URL doit être l'origine publique du site, par exemple https://jean-marius.fr (${detail})`;
    console.error(message);
    // Next journalise l'echec d'un hook mais continue de servir (des 500) :
    // seule la sortie du processus fait echouer le deploiement.
    process.exit(1);
    throw new Error(message);
  }
}
