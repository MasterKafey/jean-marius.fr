import type { APIRequestContext, Page, TestInfo } from "@playwright/test";
import { expect, test } from "./fixtures";
import { listContactMessages } from "./content";
import { AFTER_ACTION, API_URL, apiToken, login, unique } from "./helpers";

// Formulaire de contact de bout en bout : envoi reel par la Server Action,
// enregistrement par l'API, notification capturee par Mailpit (stack e2e),
// puis admin des messages. Chaque test envoie des messages d'objet unique,
// supprimes a la fin par la fixture `content`.

const SENT =
  "Merci, votre message est bien parti. Je vous réponds sous 48 heures ouvrées.";
const RATE_LIMITED = "Trop de messages envoyés. Réessayez dans une heure.";
const FORBIDDEN = "Action réservée au compte de Jean.";

/** Message non lu seme par `app:e2e:seed-contact`. */
const SEEDED_UNREAD = {
  id: "5eed0000-0000-4000-8000-000000000201",
  subject: "Exemple de message non lu",
} as const;

/** API de Mailpit de la stack e2e (MAILPIT_PORT, 8026 par defaut). */
const MAILPIT_URL =
  process.env.E2E_MAILPIT_URL ??
  `http://localhost:${process.env.MAILPIT_PORT ?? "8026"}`;

/** Objet de l'e-mail de notification pour l'objet saisi. */
function notificationSubject(subject: string): string {
  return `[jean-marius.fr] ${subject}`;
}

/**
 * Demarrage du processus de test, en secondes : distingue deux passages sur
 * la meme stack, dont le limiteur garde les envois une heure.
 */
const STARTED_AT = Math.floor(Date.now() / 1000);
/** Rang de l'IP dans ce processus : chaque appel en donne une nouvelle. */
let issued = 0;

/**
 * IP cliente propre au test : la limite de debit (3 envois par heure en e2e)
 * se compte par IP. Le front prend l'entree la plus a droite de
 * `X-Forwarded-For` et la transmet a l'API (X-Client-Ip, avec le secret
 * partage). Adresse IPv6 privee (fd00::/8), sans hasard :
 * `fd00:<projet>:<demarrage, 2 groupes>:<worker>:<rang>::1`. Le projet separe
 * mobile et desktop ; `workerIndex`, unique dans un passage (un worker
 * relance apres un echec en prend un nouveau), et le rang separent les tests,
 * `--repeat-each` et les reprises ; le demarrage separe les passages.
 */
function uniqueClientIp(testInfo: TestInfo): string {
  const project = testInfo.project.name === "mobile" ? 1 : 2;
  issued += 1;
  return [
    "fd00",
    project,
    (STARTED_AT >>> 16).toString(16),
    (STARTED_AT & 0xffff).toString(16),
    (testInfo.workerIndex & 0xffff).toString(16),
    (issued & 0xffff).toString(16),
    "",
    "1",
  ].join(":");
}

/** Les requetes de la page viennent desormais d'un visiteur d'IP unique. */
async function asVisitor(page: Page, testInfo: TestInfo): Promise<void> {
  await page.setExtraHTTPHeaders({
    "X-Forwarded-For": uniqueClientIp(testInfo),
  });
}

type ContactFields = {
  name: string;
  email: string;
  subject: string;
  message: string;
};

function fields(id: string, subject: string): ContactFields {
  return {
    name: `Claire ${id}`,
    email: `claire-${id}@e2e.test`,
    subject,
    message: `Bonjour,\nUn projet d'exemple ${id}.`,
  };
}

/** /contact, formulaire interactif (hydrate). */
async function openContactForm(page: Page): Promise<void> {
  await page.goto("/contact");
  await expect(page.locator("form[data-hydrated]")).toBeAttached();
}

async function fillContactForm(
  page: Page,
  values: ContactFields,
): Promise<void> {
  await page.getByLabel("Nom", { exact: true }).fill(values.name);
  await page.getByLabel("E-mail", { exact: true }).fill(values.email);
  await page.getByLabel("Objet", { exact: true }).fill(values.subject);
  await page.getByLabel("Message", { exact: true }).fill(values.message);
}

/**
 * Anti-robot de l'API : un envoi moins de 3 s apres l'emission du jeton est
 * ecarte sans le dire (202, rien d'enregistre). Un visiteur met plus que
 * cela ; un test, non. On attend donc que le jeton du formulaire
 * (`<emission en s>.<signature>`, champ cache) ait 4 s : une seconde de marge
 * pour l'arrondi a la seconde et l'ecart d'horloge avec le conteneur.
 */
async function waitUntilTokenIsOldEnough(page: Page): Promise<void> {
  const token = await page.locator('input[name="token"]').inputValue();
  const issuedAt = Number(token.split(".")[0]);
  expect(issuedAt, `jeton du formulaire : « ${token} »`).toBeGreaterThan(0);
  await expect
    .poll(() => Date.now() / 1000 - issuedAt, {
      message: "age du jeton du formulaire, en secondes",
      timeout: 10_000,
    })
    .toBeGreaterThanOrEqual(4);
}

async function send(page: Page): Promise<void> {
  await waitUntilTokenIsOldEnough(page);
  await page.getByRole("button", { name: "Envoyer" }).click();
}

function confirmation(page: Page) {
  return page.getByRole("status").filter({ hasText: SENT });
}

type MailpitAddress = { Address: string };
type MailpitMessage = {
  ID: string;
  Subject: string;
  From: MailpitAddress;
  ReplyTo: MailpitAddress[];
};

/** Notifications recues par Mailpit sous cet objet exact. */
async function mailsWithSubject(
  request: APIRequestContext,
  subject: string,
): Promise<MailpitMessage[]> {
  const response = await request.get(`${MAILPIT_URL}/api/v1/messages`, {
    params: { limit: 500 },
  });
  expect(response.ok(), `Mailpit : ${response.status()}`).toBe(true);
  const { messages } = (await response.json()) as {
    messages: MailpitMessage[];
  };
  return messages.filter((message) => message.Subject === subject);
}

/** Messages enregistres sous cet objet, lus par l'API (compte de Jean). */
async function storedWithSubject(request: APIRequestContext, subject: string) {
  const token = await apiToken(request, "owner");
  return (await listContactMessages(request, token)).filter(
    (message) => message.subject === subject,
  );
}

test("visitor sends a message, owner sees it unread and Mailpit received the notification", async ({
  page,
  request,
  content,
}, testInfo) => {
  const id = unique(testInfo);
  const subject = `Mission ${id}`;
  const values = fields(id, subject);
  content.trackContactSubject(subject);

  await asVisitor(page, testInfo);
  await openContactForm(page);
  await fillContactForm(page, values);
  await send(page);
  await expect(confirmation(page)).toBeVisible(AFTER_ACTION);
  await expect(confirmation(page)).toBeFocused();

  // L'API envoie la notification avant de repondre ; Mailpit peut mettre un
  // instant a l'indexer : lecture repetee, bornee, jusqu'a exactement un e-mail.
  let mails: MailpitMessage[] = [];
  await expect
    .poll(
      async () => {
        mails = await mailsWithSubject(request, notificationSubject(subject));
        return mails.length;
      },
      { message: "notifications reçues par Mailpit", timeout: 10_000 },
    )
    .toBe(1);
  const mail = mails[0] as MailpitMessage;
  expect(mail.ReplyTo.map((address) => address.Address)).toEqual([
    values.email,
  ]);
  expect(mail.From.Address).not.toBe(values.email);

  // Jean le voit non lu, avec le badge des non lus.
  await login(page, "owner");
  await expect(
    page
      .getByRole("navigation", { name: "Administration" })
      .getByRole("link", { name: /^Messages\s*\d+ messages? non lus?$/ }),
  ).toBeVisible();
  await page.goto("/admin/messages");
  const row = page.getByRole("row").filter({ hasText: subject });
  await expect(row).toHaveCount(1);
  await expect(row.getByRole("cell").first()).toHaveText("Non lu");
  await expect(row).toContainText(values.name);

  // Le lien de l'e-mail mene a ce message.
  const href = await row
    .getByRole("link", { name: subject })
    .getAttribute("href");
  const messageId = /\/admin\/messages\/([0-9a-f-]{36})$/.exec(href ?? "")?.[1];
  expect(messageId, `lien du message : ${href}`).toBeDefined();
  const body = await request.get(`${MAILPIT_URL}/api/v1/message/${mail.ID}`);
  expect(((await body.json()) as { Text: string }).Text).toContain(
    `/admin/messages/${messageId}`,
  );
});

test("honeypot submission shows confirmation but stores nothing", async ({
  page,
  request,
  content,
}, testInfo) => {
  const id = unique(testInfo);
  const subject = `Piège ${id}`;
  content.trackContactSubject(subject);

  await asVisitor(page, testInfo);
  await openContactForm(page);
  await fillContactForm(page, fields(id, subject));
  // Ce qu'un robot remplit : le champ piege, hors ecran et cache aux humains.
  await page.locator('input[name="website"]').fill("https://spam.example.com");
  await send(page);
  await expect(confirmation(page)).toBeVisible(AFTER_ACTION);

  expect(await storedWithSubject(request, subject)).toEqual([]);
  expect(await mailsWithSubject(request, notificationSubject(subject))).toEqual(
    [],
  );
  await login(page, "owner");
  await page.goto("/admin/messages");
  await expect(
    page.getByRole("link", { name: SEEDED_UNREAD.subject }),
  ).toBeVisible();
  await expect(page.getByRole("row").filter({ hasText: subject })).toHaveCount(
    0,
  );
});

test("agent gets 403 and no Messages link", async ({ page, request }) => {
  await login(page, "agent");
  const nav = page.getByRole("navigation", { name: "Administration" });
  await expect(nav.getByRole("link", { name: "Pages" })).toBeVisible();
  await expect(nav.getByRole("link", { name: /Messages/ })).toHaveCount(0);

  // Pages de l'admin : l'alerte, jamais le contenu d'un message.
  for (const path of [
    "/admin/messages",
    `/admin/messages/${SEEDED_UNREAD.id}`,
  ]) {
    await page.goto(path);
    await expect(
      page.getByRole("alert").filter({ hasText: FORBIDDEN }),
    ).toBeVisible();
    await expect(page.getByText(SEEDED_UNREAD.subject)).toHaveCount(0);
  }

  // API : liste, compteur, detail, statut et suppression.
  const token = await apiToken(request, "agent");
  const headers = { Authorization: `Bearer ${token}` };
  const base = `${API_URL}/api/admin/contact-messages`;
  const calls = [
    request.get(base, { headers }),
    request.get(`${base}/unread-count`, { headers }),
    request.get(`${base}/${SEEDED_UNREAD.id}`, { headers }),
    request.post(`${base}/${SEEDED_UNREAD.id}/status`, {
      headers,
      data: { status: "lu" },
    }),
    request.delete(`${base}/${SEEDED_UNREAD.id}`, { headers }),
  ];
  for (const response of await Promise.all(calls)) {
    expect(response.status(), response.url()).toBe(403);
    expect(await response.json()).toMatchObject({ error: "forbidden" });
  }
  // Le message seme est intact.
  const owner = await apiToken(request, "owner");
  const seeded = (await listContactMessages(request, owner)).find(
    (message) => message.id === SEEDED_UNREAD.id,
  );
  expect(seeded?.status).toBe("non_lu");
});

test("owner marks a message read, then processed, then deletes it", async ({
  page,
  request,
  content,
}, testInfo) => {
  const id = unique(testInfo);
  const subject = `Statuts ${id}`;
  content.trackContactSubject(subject);

  await asVisitor(page, testInfo);
  await openContactForm(page);
  await fillContactForm(page, fields(id, subject));
  await send(page);
  await expect(confirmation(page)).toBeVisible(AFTER_ACTION);

  await login(page, "owner");
  await page.goto("/admin/messages");
  await page.getByRole("link", { name: subject }).click();
  await expect(page).toHaveURL(/\/admin\/messages\/[0-9a-f-]{36}$/);
  const status = page.getByText(/^Statut :/);
  // Ouvrir le message ne change pas son statut.
  await expect(status).toHaveText("Statut : Non lu");
  await expect(page.getByRole("link", { name: "Répondre" })).toHaveAttribute(
    "href",
    /^mailto:claire-/,
  );

  for (const [action, label] of [
    ["Marquer comme lu", "Lu"],
    ["Marquer comme traité", "Traité"],
  ] as const) {
    const button = page.getByRole("button", { name: action });
    await expect(button).toBeEnabled();
    await button.click();
    await expect(status).toHaveText(`Statut : ${label}`, AFTER_ACTION);
  }
  await expect(
    page.getByRole("button", { name: "Marquer comme non lu" }),
  ).toBeVisible();
  // Le statut est enregistre : relu apres rechargement.
  await page.reload();
  await expect(status).toHaveText("Statut : Traité");
  expect((await storedWithSubject(request, subject))[0]?.status).toBe("traite");

  // Suppression confirmee dans la page ; « Annuler » ne supprime rien.
  const remove = page.getByRole("button", { name: "Supprimer" });
  await expect(remove).toBeEnabled();
  await remove.click();
  await page.getByRole("button", { name: "Annuler" }).click();
  await expect(remove).toBeFocused();
  await remove.click();
  await page.getByRole("button", { name: "Confirmer la suppression" }).click();
  await expect(page).toHaveURL(/\/admin\/messages(\?|$)/, AFTER_ACTION);
  await expect(
    page.getByRole("status").filter({ hasText: "Message supprimé." }),
  ).toBeVisible();
  await expect(page.getByRole("row").filter({ hasText: subject })).toHaveCount(
    0,
  );
  expect(await storedWithSubject(request, subject)).toEqual([]);
});

test("fourth submission from the same client is refused with the French message", async ({
  context,
  request,
  content,
}, testInfo) => {
  // Quatre envois, chacun apres le delai anti-robot.
  test.slow();
  const id = unique(testInfo);
  const subject = `Limite ${id}`;
  content.trackContactSubject(subject);
  // Une IP pour tout le contexte : les quatre onglets sont le meme visiteur.
  await context.setExtraHTTPHeaders({
    "X-Forwarded-For": uniqueClientIp(testInfo),
  });

  // Quatre onglets ouverts et remplis d'abord : une seule attente anti-robot.
  const openFilledTab = async (n: number): Promise<Page> => {
    const tab = await context.newPage();
    await openContactForm(tab);
    await fillContactForm(tab, {
      ...fields(id, subject),
      message: `Envoi ${n}`,
    });
    return tab;
  };
  const accepted = [
    await openFilledTab(1),
    await openFilledTab(2),
    await openFilledTab(3),
  ];
  const fourth = await openFilledTab(4);
  await waitUntilTokenIsOldEnough(fourth);

  for (const tab of accepted) {
    await tab.getByRole("button", { name: "Envoyer" }).click();
    await expect(confirmation(tab)).toBeVisible(AFTER_ACTION);
  }
  await fourth.getByRole("button", { name: "Envoyer" }).click();
  await expect(fourth.locator("form").getByRole("alert")).toHaveText(
    RATE_LIMITED,
    AFTER_ACTION,
  );
  // Rien n'est perdu : la saisie reste dans le formulaire.
  await expect(fourth.getByLabel("Message", { exact: true })).toHaveValue(
    "Envoi 4",
  );
  await expect(fourth.getByLabel("Objet", { exact: true })).toHaveValue(
    subject,
  );

  expect(await storedWithSubject(request, subject)).toHaveLength(3);
});

test("legal notice is reachable from the footer", async ({ page }) => {
  await page.goto("/contact");
  await page
    .getByRole("contentinfo")
    .getByRole("link", { name: "Mentions légales" })
    .click();
  await expect(page).toHaveURL(/\/mentions-legales$/);
  await expect(
    page.getByRole("heading", { level: 1, name: "Mentions légales" }),
  ).toBeVisible();
});

test.describe("without JavaScript", () => {
  test.use({ javaScriptEnabled: false });

  test("the form is sent natively and the confirmation renders", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Sans JavaScript ${id}`;
    content.trackContactSubject(subject);

    await asVisitor(page, testInfo);
    await page.goto("/contact");
    await expect(page.getByRole("button", { name: "Envoyer" })).toBeEnabled();
    await expect(page.locator("form[data-hydrated]")).toHaveCount(0);
    await fillContactForm(page, fields(id, subject));
    await send(page);
    await expect(confirmation(page)).toBeVisible(AFTER_ACTION);

    const stored = await storedWithSubject(request, subject);
    expect(stored.map((message) => message.status)).toEqual(["non_lu"]);
  });
});
