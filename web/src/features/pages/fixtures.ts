import type { PublicBlock } from "./getPage";

// Blocs de test complets, dans la forme renvoyee par GET /api/pages/{key}.

type Of<T extends PublicBlock["type"]> = Extract<PublicBlock, { type: T }>;

export function hero(over: Partial<Of<"hero">> = {}): Of<"hero"> {
  return {
    id: "00000000-0000-4000-8000-000000000001",
    type: "hero",
    eyebrow: "Architecte et techlead",
    title: "J'installe l'ingénierie assistée par agents.",
    lead: "Avec une qualité outillée et non promise.",
    primaryCta: { label: "Parlons de votre équipe", href: "mailto:a@b.fr" },
    secondaryCta: { label: "Voir la preuve", href: "#preuve" },
    portrait: {
      url: "/media/0123456789abcdef0123456789abcdef.png",
      alt: "Portrait de Jean Marius",
    },
    bio: "Clermont-Ferrand, remote · [À propos](/a-propos)",
    ...over,
  };
}

export function richText(over: Partial<Of<"rich_text">> = {}): Of<"rich_text"> {
  return {
    id: "00000000-0000-4000-8000-000000000002",
    type: "rich_text",
    title: "Texte libre",
    body: "# Un titre\n\n## Un sous-titre\n\nUn paragraphe.",
    ...over,
  };
}

export function steps(over: Partial<Of<"steps">> = {}): Of<"steps"> {
  return {
    id: "00000000-0000-4000-8000-000000000003",
    type: "steps",
    title: "Comment on travaille",
    numbered: true,
    items: [
      { label: null, title: "Audit court", text: "Sur votre dépôt." },
      { label: null, title: "Mise en place", text: "Les contrôles." },
      { label: null, title: "Mission", text: "De 3 à 12 mois." },
    ],
    ...over,
  };
}

export function highlight(
  over: Partial<Of<"case_study_highlight">> = {},
): Of<"case_study_highlight"> {
  return {
    id: "00000000-0000-4000-8000-000000000004",
    type: "case_study_highlight",
    eyebrow: "03 · La preuve",
    title: "archilan.fr : seul, avec des agents",
    intro: "Je préside l'association **ArchiLAN**.",
    quote: "Aucune fusion dans main n'a pu contourner les contrôles.",
    checklist: {
      title: "Ce qui bloque chaque pull request",
      items: ["PHPStan niveau max", "Règle d'architecture exécutable"],
      footnote: "Une release à chaque fusion.",
    },
    links: [
      {
        label: "Les dépôts d'ArchiLAN",
        href: "https://github.com/ArchiLAN-dev",
      },
    ],
    caseStudy: {
      slug: "plateforme-archilan",
      title: "Plateforme ArchiLAN",
      summary: "Le résumé de l'étude.",
      cover: null,
      figures: [
        {
          value: 1142,
          unit: null,
          approximate: false,
          label: "pull requests fusionnées",
          asOf: "2026-12-11",
          sourceUrl: null,
        },
        {
          value: 86.8,
          unit: "%",
          approximate: false,
          label: "de couverture",
          asOf: "2026-11-22",
          sourceUrl: null,
        },
        {
          value: 170,
          unit: null,
          approximate: true,
          label: "PR par mois",
          asOf: "2026-12-11",
          sourceUrl: null,
        },
      ],
      asOf: "2026-11-22",
    },
    ...over,
  };
}

export function checklist(
  over: Partial<Of<"checklist">> = {},
): Of<"checklist"> {
  return {
    id: "00000000-0000-4000-8000-000000000005",
    type: "checklist",
    title: "Ce que vous obtenez",
    items: ["Un audit écrit", "Trois garde-fous"],
    footnote: "Sans engagement.",
    ...over,
  };
}

export function references(
  over: Partial<Of<"references">> = {},
): Of<"references"> {
  return {
    id: "00000000-0000-4000-8000-000000000006",
    type: "references",
    title: "Références",
    items: [
      {
        period: "Depuis 2026",
        title: "Plateforme média",
        text: "Tech lead et architecte.",
        caseStudySlug: "plateforme-media",
      },
      {
        period: null,
        title: "Montelux, fintech",
        text: "Principal Engineer.",
        caseStudySlug: null,
      },
    ],
    footnote: "Et plus de 150 développeurs formés.",
    ...over,
  };
}

export function reviews(over: Partial<Of<"reviews">> = {}): Of<"reviews"> {
  return {
    id: "00000000-0000-4000-8000-000000000007",
    type: "reviews",
    title: "Ce qu'en disent ceux qui ont travaillé avec moi",
    max: 3,
    reviews: [
      {
        text: "Un travail remarquable.",
        author: "Claire Martin",
        authorRole: "CTO",
        source: "malt",
        sourceUrl: "https://www.malt.fr/profile/exemple",
        rating: 5,
      },
      {
        text: "Très bonne collaboration.",
        author: "Paul Durand",
        authorRole: null,
        source: "linkedin",
        sourceUrl: "https://www.linkedin.com/in/exemple",
        rating: null,
      },
    ],
    ...over,
  };
}

export function faq(over: Partial<Of<"faq">> = {}): Of<"faq"> {
  return {
    id: "00000000-0000-4000-8000-000000000008",
    type: "faq",
    title: "Questions fréquentes",
    items: [
      {
        question: "Travaillez-vous en remote ?",
        answer: "Oui, *ou* en hybride.",
      },
    ],
    ...over,
  };
}

export function cta(over: Partial<Of<"cta">> = {}): Of<"cta"> {
  return {
    id: "00000000-0000-4000-8000-000000000009",
    type: "cta",
    title: "Commencez par un audit court",
    text: "Ensuite, une mission de 3 à 12 mois.",
    button: { label: "Demander un audit", href: "mailto:a@b.fr" },
    secondary: { label: "ou m'écrire directement", href: "/a-propos" },
    showAvailability: true,
    ...over,
  };
}

export function keyFigures(
  over: Partial<Of<"key_figures">> = {},
): Of<"key_figures"> {
  return {
    id: "00000000-0000-4000-8000-00000000000a",
    type: "key_figures",
    eyebrow: "La preuve",
    title: "Un projet mené seul, avec des agents",
    items: [
      {
        value: 290000,
        unit: null,
        label: "lignes applicatives",
        approximate: false,
      },
      { value: 69, unit: "%", label: "de couverture", approximate: false },
      {
        value: 170,
        unit: null,
        label: "pull requests par mois",
        approximate: true,
      },
      { value: 124, unit: null, label: "releases", approximate: false },
    ],
    footnote: "Mesuré sur les dépôts du projet.",
    ...over,
  };
}
