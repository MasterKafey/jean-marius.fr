import type { Metadata } from "next";
import { NotFoundContent } from "@/features/site/NotFoundContent";
import { SiteFooter } from "@/features/site/SiteFooter";
import { SiteHeader } from "@/features/site/SiteHeader";

export const metadata: Metadata = { title: "Page introuvable — Jean Marius" };

// Adresse qu'aucune route ne connaît : rendue sous le seul gabarit racine, elle
// reprend donc elle-même l'en-tête et le pied de page du site.
export default function NotFound() {
  return (
    <div className="site-shell">
      <SiteHeader />
      <NotFoundContent />
      <SiteFooter />
    </div>
  );
}
