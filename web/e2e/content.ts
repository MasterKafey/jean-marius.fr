import { randomUUID } from "node:crypto";
import { expect, type APIRequestContext, type Page } from "@playwright/test";
import { API_URL, AFTER_ACTION, api, apiToken } from "./helpers";

// Pages en blocs, etudes de cas et avis : donnees semees par
// `app:e2e:seed-pages`, et aides de mise en place par l'API reelle.

/** Contenu de l'accueil seme (maquette « Signature »). */
export const HOME = {
  heroTitle:
    "J'installe l'ingénierie assistée par agents dans les équipes produit.",
  contact: "Parlons de votre équipe",
  message: "Plus de code, sans perdre la main sur la prod",
  figures: "Quelques repères",
  proof: "archilan.fr : depuis mai 2026, seul, avec des agents",
  how: "Comment on travaille",
  references: "Références",
  reviews: "Ce qu'en disent ceux qui ont travaillé avec moi",
  cta: "Commencez par un audit court",
} as const;

/** Chiffres cles semes sur l'accueil (bloc 3), tels qu'affiches. */
export const HOME_FIGURES = [
  { label: "Modules", value: "12" },
  { label: "Couverture de tests", value: "86,5 %" },
  { label: "Tests automatisés", value: "≈ 1 500" },
  { label: "Contrôles bloquants", value: "7" },
] as const;

/**
 * Six chiffres semes sur /realisations, unites de huit caracteres (le
 * maximum) : le cas le plus large d'une cellule de 148 px a 360 px.
 */
export const PORTFOLIO_FIGURES = {
  title: "Chiffres de démonstration",
  values: [
    "≈ 250 000 requêtes",
    "1 200 fichiers",
    "48 branches",
    "3 600 messages",
    "120 versions",
    "15 machines",
  ],
} as const;

/** Etude de cas publiee par le seed, mise en avant sur l'accueil. */
export const SEEDED_CASE_STUDY = {
  slug: "archilan-fr",
  title: "archilan.fr",
} as const;

export const IMAGE_REFUSED =
  "Seules les images du site sont acceptées : envoyez l'image dans l'admin.";

export type PageKey = "accueil" | "offre" | "a-propos" | "realisations";

export type Block = { id: string; type: string } & Record<string, unknown>;

export type PageContent = {
  seoTitle: string | null;
  description: string;
  blocks: Block[];
};

export type PageView = {
  key: PageKey;
  version: number;
  content: PageContent;
  pendingRevision: { content: PageContent } | null;
};

export function readPage(
  request: APIRequestContext,
  token: string,
  key: PageKey,
): Promise<PageView> {
  return api<PageView>(request, token, "GET", `/api/admin/pages/${key}`);
}

/** Modification directe de Jean (sans revision) : la page en ligne change. */
export async function editPage(
  request: APIRequestContext,
  key: PageKey,
  changes: Partial<PageContent>,
): Promise<PageView> {
  const token = await apiToken(request, "owner");
  const page = await readPage(request, token, key);
  const result = await api<{ page: PageView }>(
    request,
    token,
    "PUT",
    `/api/admin/pages/${key}`,
    { version: page.version, changes, asRevision: false },
  );
  return result.page;
}

/**
 * Remet une page dans l'etat lu avant le test : la revision eventuelle est
 * rejetee, puis le contenu d'origine est reecrit (sans effet s'il n'a pas
 * change). Les tests suivants, et Lighthouse, retrouvent l'accueil seme.
 */
export async function restorePage(
  request: APIRequestContext,
  key: PageKey,
  content: PageContent,
): Promise<void> {
  const token = await apiToken(request, "owner");
  let page = await readPage(request, token, key);
  if (page.pendingRevision !== null) {
    page = await api<PageView>(
      request,
      token,
      "POST",
      `/api/admin/pages/${key}/revision/reject`,
      { version: page.version },
    );
  }
  await api(request, token, "PUT", `/api/admin/pages/${key}`, {
    version: page.version,
    changes: content,
    asRevision: false,
  });
}

/** Bloc « Étude de cas mise en avant », a ajouter a une page. */
export function highlightBlock(caseStudyId: string, title: string): Block {
  return {
    id: randomUUID(),
    type: "case_study_highlight",
    eyebrow: null,
    caseStudyId,
    title,
    intro: null,
    quote: null,
    checklist: null,
    links: [],
  };
}

export type CaseStudyView = {
  id: string;
  version: number;
  status: string;
  content: { title: string; slug: string };
};

/** Brouillon complet (pret a publier), au nom du compte du jeton. */
export function createCaseStudy(
  request: APIRequestContext,
  token: string,
  fields: { title: string; slug: string },
): Promise<CaseStudyView> {
  return api<CaseStudyView>(request, token, "POST", "/api/admin/case-studies", {
    ...fields,
    description: `Description de ${fields.title}.`,
    summary: `Résumé de ${fields.title}.`,
    body: `Contenu de ${fields.title}.`,
  });
}

/**
 * Retire une etude de cas creee par un test (compte de Jean) : depubliee si
 * elle est en ligne, puis supprimee. Deja supprimee : rien a faire.
 */
export async function deleteCaseStudy(
  request: APIRequestContext,
  token: string,
  id: string,
): Promise<void> {
  const path = `/api/admin/case-studies/${id}`;
  const headers = { Authorization: `Bearer ${token}` };
  const read = await request.get(`${API_URL}${path}`, { headers });
  if (read.status() === 404) {
    return;
  }
  expect(read.ok(), `GET ${path} : ${read.status()}`).toBe(true);
  let caseStudy = (await read.json()) as CaseStudyView;
  if (caseStudy.status === "published") {
    caseStudy = await api<CaseStudyView>(
      request,
      token,
      "POST",
      `${path}/unpublish`,
      { version: caseStudy.version },
    );
  }
  const response = await request.delete(`${API_URL}${path}`, {
    headers,
    data: { version: caseStudy.version },
  });
  expect(response.status(), `DELETE ${path}`).toBe(204);
}

/** Supprime un avis cree par un test (compte de Jean). Deja supprime : rien a faire. */
export async function deleteReview(
  request: APIRequestContext,
  token: string,
  id: string,
): Promise<void> {
  const path = `/api/admin/reviews/${id}`;
  const response = await request.delete(`${API_URL}${path}`, {
    headers: { Authorization: `Bearer ${token}` },
  });
  expect([204, 404], `DELETE ${path}`).toContain(response.status());
}

/** Editeur de blocs interactif : `data-hydrated` pose et « Enregistrer » actif. */
export async function openPageEditor(page: Page, key: PageKey): Promise<void> {
  await page.goto(`/admin/pages/${key}`);
  await expect(page.locator("form[data-hydrated]")).toBeAttached();
  await expect(
    page.getByRole("button", { name: "Enregistrer", exact: true }),
  ).toBeEnabled();
}

/** Region `role="status"` de l'editeur de blocs. */
export function editorStatus(page: Page) {
  return page.locator("form[data-hydrated]").getByRole("status");
}

/** Le `<details>` d'un bloc, par son resume (« 5. Étapes — Comment on travaille »), ouvert. */
export async function openBlock(page: Page, summary: string) {
  const block = page.locator("details", {
    has: page.locator("summary", { hasText: summary }),
  });
  await block.locator("summary").click();
  await expect(block).toHaveAttribute("open", "");
  return block;
}

/** Titres h2 de la page publique, dans l'ordre. */
export function sectionTitles(page: Page): Promise<string[]> {
  return page.locator("main h2").allInnerTexts();
}

/**
 * Formulaire du cycle de vie d'une etude de cas : publie a une date passee
 * (en ligne tout de suite) et attend la confirmation.
 */
export async function publishFromAdmin(page: Page): Promise<void> {
  const lifecycle = page.getByRole("form", { name: "Cycle de vie" });
  await expect(
    lifecycle.getByRole("button", { name: "Publier" }),
  ).toBeEnabled();
  await lifecycle.getByLabel("Date de publication").fill("2026-12-01T10:00");
  await lifecycle.getByRole("button", { name: "Publier" }).click();
  await expect(lifecycle.getByRole("status")).toHaveText(
    "Étude de cas publiée.",
    AFTER_ACTION,
  );
}

// --- Messages de contact ------------------------------------------------------

export type ContactMessageView = {
  id: string;
  name: string;
  email: string;
  subject: string;
  status: "non_lu" | "lu" | "traite" | "indesirable";
};

/**
 * Tous les messages de contact (compte de Jean) : ceux de l'onglet
 * « Messages », non lus d'abord, puis les indesirables, que la liste sans
 * filtre ne rend pas.
 */
export async function listContactMessages(
  request: APIRequestContext,
  token: string,
): Promise<ContactMessageView[]> {
  const path = "/api/admin/contact-messages";
  const [kept, unwanted] = await Promise.all([
    api<ContactMessageView[]>(request, token, "GET", path),
    api<ContactMessageView[]>(
      request,
      token,
      "GET",
      `${path}?statut=indesirable`,
    ),
  ]);
  return [...kept, ...unwanted];
}

/** Supprime les messages de cet objet (compte de Jean). Aucun : rien a faire. */
export async function deleteContactMessages(
  request: APIRequestContext,
  token: string,
  subject: string,
): Promise<void> {
  for (const message of await listContactMessages(request, token)) {
    if (message.subject !== subject) {
      continue;
    }
    const path = `/api/admin/contact-messages/${message.id}`;
    const response = await request.delete(`${API_URL}${path}`, {
      headers: { Authorization: `Bearer ${token}` },
    });
    expect([204, 404], `DELETE ${path}`).toContain(response.status());
  }
}
