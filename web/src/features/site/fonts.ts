import { IBM_Plex_Mono, IBM_Plex_Sans } from "next/font/google";

// Polices auto-hebergees par next/font : sous-ensemble latin, `swap` pour
// afficher le texte sans attendre. Exposees en variables CSS sur <html>.
const text = IBM_Plex_Sans({
  subsets: ["latin"],
  weight: ["400", "500", "600"],
  display: "swap",
  variable: "--font-text",
});

const mono = IBM_Plex_Mono({
  subsets: ["latin"],
  weight: ["400", "500"],
  display: "swap",
  variable: "--font-mono",
  // Titres et texte d'abord : la mono ne sert qu'aux sur-titres et chiffres.
  preload: false,
});

export const fontVariables = [text.variable, mono.variable].join(" ").trim();
