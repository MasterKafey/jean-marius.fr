import type { Metadata, Viewport } from "next";
import type { ReactNode } from "react";
import { fontVariables } from "@/features/site/fonts";
import "@/styles/tokens.css";
import "./globals.css";

export const metadata: Metadata = {
  title:
    "Jean Marius — Architecte et techlead, ingénierie assistée par agents IA",
  description:
    "Jean Marius, architecte et techlead : j'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise.",
};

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
