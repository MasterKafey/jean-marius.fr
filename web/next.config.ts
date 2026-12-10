import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  output: "standalone",
  experimental: {
    serverActions: {
      // Image de couverture jusqu'a 5 Mo (limite de l'API) + enveloppe multipart.
      bodySizeLimit: "6mb",
    },
  },
};

export default nextConfig;
