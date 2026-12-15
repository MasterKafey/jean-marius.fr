import type { Metadata, Viewport } from "next";
import type { ReactNode } from "react";
import { connection } from "next/server";
import {
  isIndexable,
  SITE_TITLE,
  siteUrl,
  TITLE_TEMPLATE,
} from "@/features/seo/siteConfig";
import { fontVariables } from "@/features/site/fonts";
import "@/styles/tokens.css";
import "./globals.css";

/**
 * Metadonnees communes. `SITE_URL` et `SITE_INDEXABLE` sont lues a la requete :
 * `connection()` empeche l'evaluation au build (l'image est construite une
 * fois pour tous les environnements, et `siteUrl()` leve en production sans
 * `SITE_URL`).
 */
export async function generateMetadata(): Promise<Metadata> {
  await connection();
  const metadata: Metadata = {
    metadataBase: new URL(siteUrl()),
    title: { default: SITE_TITLE, template: TITLE_TEMPLATE },
    description:
      "Jean Marius, architecte et techlead : j'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise.",
    openGraph: { siteName: "Jean Marius", locale: "fr_FR", type: "website" },
  };
  if (!isIndexable()) {
    metadata.robots = { index: false, follow: false };
  }
  return metadata;
}

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
};

// Aucun en-tete ici : l'en-tete public vit dans `(site)/layout.tsx`, l'admin
// a le sien. Chaque page rend `<main id="contenu">`, cible du lien d'evitement.
export default function RootLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  return (
    <html lang="fr" className={fontVariables}>
      <body>
        <a href="#contenu" className="skip-link">
          Aller au contenu
        </a>
        {children}
      </body>
    </html>
  );
}
