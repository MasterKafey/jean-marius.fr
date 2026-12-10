import path from "node:path";
import { defineConfig } from "vitest/config";

const src = path.resolve(import.meta.dirname, "src");

// Environnement par defaut : node. Les tests de composants passent en jsdom
// via un commentaire en tete de fichier : `// @vitest-environment jsdom`.
export default defineConfig({
  resolve: {
    alias: {
      "@": src,
      // `server-only` leve une erreur hors bundle serveur Next : on le neutralise.
      "server-only": path.resolve(import.meta.dirname, "test/empty-module.ts"),
    },
  },
  test: {
    environment: "node",
    include: ["src/**/*.test.{ts,tsx}"],
    setupFiles: ["test/setup.ts"],
    restoreMocks: true,
    unstubEnvs: true,
    unstubGlobals: true,
  },
});
