import { readFile } from "node:fs/promises";
import { ImageResponse } from "next/og";

export const SHARE_IMAGE_SIZE = { width: 1200, height: 630 };
export const SHARE_IMAGE_TYPE = "image/png";
export const POSITIONING =
  "J'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise.";

// Theme sombre du site (valeurs de styles/tokens.css). Le violet ne sert
// qu'au trait de signature : jamais en fond, aucun degrade.
const BACKGROUND = "#0d1526";
const TEXT = "#e6e9ef";
const MUTED = "#7d889c";
const LINE = "#243250";
const ACCENT = "#a79af0";

/**
 * IBM Plex Sans SemiBold, committee (licence OFL) : aucun appel reseau. Le
 * bundler copie le fichier et reecrit l'URL ; il est lu sur le disque
 * (`fetch` de Node ne sait pas lire une URL `file:`).
 */
export async function loadFont(): Promise<Buffer | null> {
  try {
    return await readFile(
      new URL("./fonts/IBMPlexSans-SemiBold.ttf", import.meta.url),
    );
  } catch (error) {
    // L'image reste servie avec la police par defaut, mais la panne se voit.
    console.error(
      "Image de partage : police de l'image de partage illisible",
      error,
    );
    return null;
  }
}

/** Taille du titre selon sa longueur, pour qu'il tienne dans le cadre. */
function titleSize(title: string): number {
  if (title.length > 110) return 44;
  if (title.length > 70) return 54;
  return 66;
}

/** Image de partage 1200 x 630 : un titre, et « Jean Marius » en signature. */
export async function shareImage(title: string): Promise<ImageResponse> {
  const font = await loadFont();
  return new ImageResponse(
    <div
      style={{
        width: "100%",
        height: "100%",
        display: "flex",
        flexDirection: "column",
        justifyContent: "space-between",
        background: BACKGROUND,
        color: TEXT,
        padding: "72px 80px",
        fontFamily: font ? "IBM Plex Sans" : "sans-serif",
        fontWeight: 600,
      }}
    >
      <div
        style={{
          display: "flex",
          fontSize: titleSize(title),
          lineHeight: 1.12,
          letterSpacing: "-0.015em",
        }}
      >
        {title}
      </div>
      <div
        style={{
          display: "flex",
          alignItems: "center",
          paddingTop: 32,
          borderTop: `2px solid ${LINE}`,
          fontSize: 32,
          color: MUTED,
        }}
      >
        <div
          style={{
            display: "flex",
            width: 32,
            height: 3,
            background: ACCENT,
            marginRight: 20,
          }}
        />
        Jean Marius
      </div>
    </div>,
    {
      ...SHARE_IMAGE_SIZE,
      fonts: font
        ? [{ name: "IBM Plex Sans", data: font, weight: 600, style: "normal" }]
        : undefined,
    },
  );
}
