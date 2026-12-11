import { Inter, JetBrains_Mono, Space_Grotesk } from "next/font/google";

// Polices auto-hebergees par next/font : sous-ensemble latin, `swap` pour
// afficher le texte sans attendre. Exposees en variables CSS sur <html>.
const display = Space_Grotesk({
  subsets: ["latin"],
  weight: ["500", "700"],
  display: "swap",
  variable: "--font-display",
});

const text = Inter({
  subsets: ["latin"],
  weight: ["400", "500", "600"],
  display: "swap",
  variable: "--font-text",
});

const mono = JetBrains_Mono({
  subsets: ["latin"],
  weight: ["500", "700"],
  display: "swap",
  variable: "--font-mono",
  // Titres et texte d'abord : la mono ne sert qu'aux sur-titres et chiffres.
  preload: false,
});

export const fontVariables = [display.variable, text.variable, mono.variable]
  .join(" ")
  .trim();
