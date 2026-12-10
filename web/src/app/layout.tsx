import type { Metadata, Viewport } from "next";
import Link from "next/link";
import type { ReactNode } from "react";
import { AvailabilityBadge } from "@/features/availability/AvailabilityBadge";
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

export default function RootLayout({
  children,
}: Readonly<{ children: ReactNode }>) {
  return (
    <html lang="fr">
      <body>
        <header className="site-header">
          <AvailabilityBadge />
          <nav aria-label="Principal" className="site-nav">
            <Link href="/articles">Articles</Link>
          </nav>
        </header>
        {children}
      </body>
    </html>
  );
}
