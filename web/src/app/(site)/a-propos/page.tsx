import type { Metadata } from "next";
import { JsonLd } from "@/features/seo/JsonLd";
import { personLd, professionalServiceLd } from "@/features/seo/structuredData";
import {
  pageMetadata,
  renderBlockPage,
  requirePage,
} from "@/features/pages/sitePage";

export function generateMetadata(): Promise<Metadata> {
  return pageMetadata("a-propos");
}

export default async function AboutPage() {
  const main = await renderBlockPage("a-propos", await requirePage("a-propos"));
  return (
    <>
      <JsonLd data={personLd()} />
      <JsonLd data={professionalServiceLd()} />
      {main}
    </>
  );
}
