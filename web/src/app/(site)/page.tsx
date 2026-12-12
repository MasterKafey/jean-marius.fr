import type { Metadata } from "next";
import { connection } from "next/server";
import { getPage } from "@/features/pages/getPage";
import { pageMetadata, renderBlockPage } from "@/features/pages/sitePage";
import { JsonLd } from "@/features/seo/JsonLd";
import { personLd, professionalServiceLd } from "@/features/seo/structuredData";
import { CONTACT } from "@/features/site/navigation";
import styles from "./page.module.css";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("accueil");
}

/**
 * Accroche statique : l'accueil reste affichable (200) quand l'API ne repond
 * pas, ou tant que la page Accueil n'a aucun bloc. Aucune zone de
 * disponibilite : elle viendrait de la meme API.
 */
function StaticHome() {
  return (
    <main id="contenu" className={styles.main}>
      <h1 className={styles.title}>
        J&apos;installe l&apos;ingénierie assistée par agents dans les équipes
        produit.
      </h1>
      <p className={styles.lead}>Avec une qualité outillée et non promise.</p>
      <a className={styles.contact} href={CONTACT.href}>
        Me contacter
      </a>
    </main>
  );
}

export default async function HomePage() {
  // Lue a chaque requete : jamais une accueil figee (ou de secours) au build.
  await connection();
  const page = await getPage("accueil");
  const main =
    page === null || page.blocks.length === 0 ? (
      <StaticHome />
    ) : (
      await renderBlockPage("accueil", page)
    );
  return (
    <>
      <JsonLd data={personLd()} />
      <JsonLd data={professionalServiceLd()} />
      {main}
    </>
  );
}
