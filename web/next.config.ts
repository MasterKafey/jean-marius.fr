import type { NextConfig } from "next";

import { legacyRedirects } from "./src/features/seo/legacyRedirects";

const nextConfig: NextConfig = {
  output: "standalone",
  // Les barres finales sont retirées par la dernière règle de legacyRedirects.
  skipTrailingSlashRedirect: true,
  async redirects() {
    return legacyRedirects();
  },
  experimental: {
    serverActions: {
      // Image de couverture jusqu'a 5 Mo (limite de l'API) + enveloppe multipart.
      bodySizeLimit: "6mb",
    },
  },
};

export default nextConfig;
