import type { MetadataRoute } from "next";
import { connection } from "next/server";
import { canonical, isIndexable } from "@/features/seo/siteConfig";

export default async function robots(): Promise<MetadataRoute.Robots> {
  await connection();
  return {
    rules: isIndexable()
      ? { userAgent: "*", allow: "/", disallow: ["/admin", "/api"] }
      : { userAgent: "*", disallow: "/" },
    sitemap: canonical("/sitemap.xml"),
  };
}
