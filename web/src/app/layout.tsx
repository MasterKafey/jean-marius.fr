import type { Metadata, Viewport } from "next";
import type { ReactNode } from "react";
import { AvailabilityBadge } from "@/features/availability/AvailabilityBadge";
import "./globals.css";

export const metadata: Metadata = {
  title:
    "Jean Marius — Architecte et techlead, ingénierie assistée par agents IA",
  description:
    "Jean Marius, architecte et techlead : j'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise.",
};

// Le badge de disponibilite depend de l'API, injoignable au `next build` : sans
// ceci, la page serait prerendue sans badge et jamais rafraichie (aucun tag
// enregistre, donc `updateTag("availability")` n'aurait rien a invalider).
// Le cache de donnees (60 s + tag) reste en place dans `getAvailability`.
export const dynamic = "force-dynamic";

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  return (
    <html lang="fr">
      <body>
        <header className="site-header">
          <AvailabilityBadge />
        </header>
        {children}
      </body>
    </html>
  );
}
