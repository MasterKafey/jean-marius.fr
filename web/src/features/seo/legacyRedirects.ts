// Redirections 301 des anciennes URL WordPress vers les pages du site.
// On utilise `statusCode: 301` et non `permanent: true` (qui donne un 308).

export type LegacyRedirect = {
  source: string;
  destination: string;
  statusCode: 301;
  has?: { type: "query"; key: string }[];
};

// Anciennes URL connues et leur destination. Exportées pour que les tests e2e
// vérifient exactement la table appliquée. Chaque source est acceptée avec et
// sans barre finale (`{/}?`).
export const LEGACY_URLS: ReadonlyArray<readonly [string, string]> = [
  ["/2026/04/18/odin", "/realisations/odin"],
  [
    "/2026/02/23/responsabilite-technique-sans-pouvoir-decisionnel",
    "/articles/responsabilite-technique-sans-pouvoir-decisionnel",
  ],
  ["/2025/03/11/archilan", "/articles/archilan"],
  ["/2025/03/11/discord-bot-template", "/articles"],
  ["/2025/01/11/ma-certification-symfony", "/a-propos"],
  ["/2025/01/03/quest-ce-que-le-randomizer-multi-world", "/articles/archilan"],
  [
    "/2024/12/23/formation-sur-la-programmation-orientee-objet-en-python",
    "/offre",
  ],
  ["/2024/12/18/infrastructure-devops-cle-en-main", "/realisations"],
  ["/category/missions", "/realisations"],
  ["/category/snippets", "/articles"],
  ["/category/non-classe", "/articles"],
  ["/category/evenement", "/articles/archilan"],
];

const PATTERNS: ReadonlyArray<readonly [string, string]> = [
  // Article daté inconnu, archives par mois et par année, pagination.
  ["/:yyyy(\\d{4})/:mm(\\d{2})/:dd(\\d{2})/:slug", "/articles"],
  ["/:yyyy(\\d{4})/:mm(\\d{2})", "/articles"],
  ["/:yyyy(\\d{4})", "/articles"],
  ["/page/:n(\\d+)", "/articles"],
  // Flux et auteurs.
  ["/feed", "/articles"],
  ["/comments/feed", "/articles"],
  ["/category/:x/feed", "/articles"],
  ["/author/:x", "/a-propos"],
];

export function legacyRedirects(): LegacyRedirect[] {
  const rules: LegacyRedirect[] = [...LEGACY_URLS, ...PATTERNS].map(
    ([source, destination]) => ({
      source: `${source}{/}?`,
      destination,
      statusCode: 301,
    }),
  );

  rules.push({
    // Next ajoute la requête entrante à la destination : `/?p=275` donne
    // `/articles?p=275`. C'est accepté.
    source: "/",
    has: [{ type: "query", key: "p" }],
    destination: "/articles",
    statusCode: 301,
  });

  // Dernière règle : barre finale retirée (skipTrailingSlashRedirect est actif).
  // `.+` exclut `/` ; `/_next/*`, `/media/*` et `/wp-admin/*` ne sont pas redirigés (404 pour wp-admin).
  rules.push({
    source: "/:path((?!_next/|media/|wp-admin(?:/|$)).+)/",
    destination: "/:path",
    statusCode: 301,
  });

  return rules;
}
