import { ImageResponse } from "next/og";

export const SHARE_IMAGE_SIZE = { width: 1200, height: 630 };
export const SHARE_IMAGE_TYPE = "image/png";
export const POSITIONING =
  "J'installe l'ingénierie assistée par agents dans les équipes produit, avec une qualité outillée et non promise.";

// Identite « Signature », theme clair (valeurs de styles/tokens.css).
const BACKGROUND = "#f6f7fb";
const TEXT = "#12162b";
const MUTED = "#4b5470";
const ACCENT = "#4b36c9";

/** Space Grotesk Bold, committee (licence OFL) : aucun appel reseau. */
async function loadFont(): Promise<ArrayBuffer | null> {
  try {
    const response = await fetch(
      new URL("./fonts/SpaceGrotesk-Bold.ttf", import.meta.url),
    );
    return await response.arrayBuffer();
  } catch {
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
        borderLeft: `16px solid ${ACCENT}`,
        fontFamily: font ? "Space Grotesk" : "sans-serif",
        fontWeight: 700,
      }}
    >
      <div
        style={{
          display: "flex",
          fontSize: titleSize(title),
          lineHeight: 1.15,
          letterSpacing: "-0.02em",
        }}
      >
        {title}
      </div>
      <div
        style={{
          display: "flex",
          alignItems: "center",
          fontSize: 34,
          color: MUTED,
        }}
      >
        <div
          style={{
            display: "flex",
            width: 40,
            height: 8,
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
        ? [{ name: "Space Grotesk", data: font, weight: 700, style: "normal" }]
        : undefined,
    },
  );
}
