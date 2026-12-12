import type { Metadata } from "next";
import { NotFoundContent } from "@/features/site/NotFoundContent";

export const metadata: Metadata = { title: "Page introuvable — Jean Marius" };

// `notFound()` d'une page du site (étude de cas inconnue…) : rendue dans le
// gabarit du site, en-tête et pied de page compris.
export default function SiteNotFound() {
  return <NotFoundContent />;
}
