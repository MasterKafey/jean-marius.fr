import type { Metadata } from "next";
import {
  pageMetadata,
  renderBlockPage,
  requirePage,
} from "@/features/pages/sitePage";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("offre");
}

export default async function OfferPage() {
  return renderBlockPage("offre", await requirePage("offre"));
}
