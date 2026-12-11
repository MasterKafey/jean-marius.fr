import type { Metadata } from "next";
import {
  pageMetadata,
  renderBlockPage,
  requirePage,
} from "@/features/pages/sitePage";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("a-propos");
}

export default async function AboutPage() {
  return renderBlockPage("a-propos", await requirePage("a-propos"));
}
