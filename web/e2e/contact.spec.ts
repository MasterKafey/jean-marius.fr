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

/** Fin du chargement de /contact, horloge de l'hote (voir l'attente du jeton). */
const openedAt = new WeakMap<Page, number>();

/** /contact charge ; le jeton du formulaire est deja emis. */
async function openContactPage(page: Page): Promise<void> {
  await page.goto("/contact");
  openedAt.set(page, Date.now());
}

/** /contact, formulaire interactif (hydrate). */
async function openContactForm(page: Page): Promise<void> {
  await openContactPage(page);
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
 *
 * Cet ecart n'est pas toujours petit : sous Docker Desktop (Windows), l'horloge
 * de la VM derive et se recale par sauts, jusqu'a 2 s de retard sur l'hote.
 * L'heure d'emission seule ne suffit donc pas : on attend aussi 4 s de temps
 * reel depuis l'ouverture de la page, mesurees par l'hote seul. Le jeton est
 * emis avant la fin du chargement : son age reel est au moins celui-la.
 */
async function waitUntilTokenIsOldEnough(page: Page): Promise<void> {
  const token = await page.locator('input[name="token"]').inputValue();
  const issuedAt = Number(token.split(".")[0]);
  expect(issuedAt, `jeton du formulaire : « ${token} »`).toBeGreaterThan(0);
  const loadedAt = openedAt.get(page) ?? Date.now();
  await expect
    .poll(
      () =>
        Math.min(Date.now() / 1000 - issuedAt, (Date.now() - loadedAt) / 1000),
      {
        message: "age du jeton du formulaire, en secondes",
        timeout: 10_000,
      },
    )
    .toBeGreaterThanOrEqual(4);
}

/**
 * Preuve de travail : le widget ALTCHA invisible la resout au chargement et ne
 * pose le champ cache `altcha` qu'une fois trouvee. Un envoi sans elle part en
 * quarantaine. Avant chaque envoi avec JavaScript, on l'attend donc.
 */
async function waitUntilProofIsSolved(page: Page): Promise<void> {
  const proof = page.locator('form input[name="altcha"]');
  await expect(proof, "preuve ALTCHA resolue").toHaveCount(1, {
    timeout: 20_000,
  });
  await expect(proof).not.toHaveValue("");
}

/** Envoi avec JavaScript : jeton assez vieux et preuve resolue. */
async function send(page: Page): Promise<void> {
  await waitUntilTokenIsOldEnough(page);
  await waitUntilProofIsSolved(page);
  await page.getByRole("button", { name: "Envoyer" }).click();
}

/** Envoi natif, sans JavaScript : ni widget ni preuve, seul le jeton compte. */
async function sendWithoutJavaScript(page: Page): Promise<void> {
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

/**
 * Aucune notification sous cet objet. L'API envoie l'e-mail avant de
 * repondre, mais Mailpit peut mettre un instant a l'indexer : on relit la
 * boite pendant quelques secondes, et chaque lecture doit etre vide.
 */
async function expectNoMail(
  request: APIRequestContext,
  subject: string,
): Promise<void> {
  const deadline = Date.now() + 4_000;
  do {
    expect(
      await mailsWithSubject(request, notificationSubject(subject)),
      `aucune notification pour « ${subject} »`,
    ).toEqual([]);
    await new Promise((resolve) => setTimeout(resolve, 500));
  } while (Date.now() < deadline);
}

/** Onglet de la liste des messages de l'admin (Jean deja connecte). */
async function openMessagesTab(
  page: Page,
  tab: "Messages" | "Indésirables",
): Promise<void> {
  await page.goto(
    tab === "Messages"
      ? "/admin/messages"
      : "/admin/messages?statut=indesirable",
  );
  await expect(
    page
      .getByRole("navigation", { name: "Messages" })
      .getByRole("link", { name: tab, exact: true }),
  ).toHaveAttribute("aria-current", "page");
}

/** Ligne du message de cet objet dans la liste affichee. */
function messageRow(page: Page, subject: string) {
  return page.getByRole("row").filter({ hasText: subject });
}

/**
 * Le message de cet objet est dans l'onglet attendu, avec ce statut, et
 * absent de l'autre onglet.
 */
async function expectMessageIn(
  page: Page,
  subject: string,
  tab: "Messages" | "Indésirables",
): Promise<void> {
  const other = tab === "Messages" ? "Indésirables" : "Messages";
  await openMessagesTab(page, other);
  await expect(messageRow(page, subject)).toHaveCount(0);
  await openMessagesTab(page, tab);
  const row = messageRow(page, subject);
  await expect(row).toHaveCount(1);
  await expect(row.getByRole("cell").first()).toHaveText(
    tab === "Messages" ? "Non lu" : "Indésirable",
  );
}

/** Message de deux liens : quarantaine (2 URL ou plus). */
function withTwoLinks(values: ContactFields, id: string): ContactFields {
  return {
    ...values,
    message: `Voir https://example.com/a-${id} et https://example.com/b-${id}`,
  };
}

/** Etat du widget ALTCHA invisible (`error`, `verifying`, `verified`...). */
async function widgetState(page: Page): Promise<string | null> {
  return page
    .locator("altcha-widget")
    .evaluate((element) =>
      typeof (element as { getState?: unknown }).getState === "function"
        ? (element as unknown as { getState: () => string }).getState()
        : null,
    );
}

/** Boites de dialogue natives (`alert`...) ouvertes par la page, refermees. */
function recordDialogs(page: Page): string[] {
  const dialogs: string[] = [];
  page.on("dialog", (dialog) => {
    dialogs.push(dialog.message());
    void dialog.dismiss();
  });
  return dialogs;
}

/**
 * Envoi sans preuve prete : le formulaire passe la validation native (aucune
 * bulle, rien de bloque), part sans champ `altcha` et affiche la confirmation.
 */
async function sendWithoutProof(page: Page): Promise<void> {
  await waitUntilTokenIsOldEnough(page);
  await expect(page.locator('form input[name="altcha"]')).toHaveCount(0);
  expect(
    await page
      .locator("form")
      .evaluate((form) => (form as HTMLFormElement).checkValidity()),
    "validation native du formulaire",
  ).toBe(true);
  await page.getByRole("button", { name: "Envoyer" }).click();
  await expect(confirmation(page)).toBeVisible(AFTER_ACTION);
}

/** Visiteur avec JavaScript : formulaire rempli puis envoye, confirmation affichee. */
async function submitWithJavaScript(
  page: Page,
  testInfo: TestInfo,
  values: ContactFields,
): Promise<void> {
  await asVisitor(page, testInfo);
  await openContactForm(page);
  await fillContactForm(page, values);
  await send(page);
  await expect(confirmation(page)).toBeVisible(AFTER_ACTION);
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
    // Corps unique : un doublon sur 30 jours partirait en quarantaine.
    await fillContactForm(tab, {
      ...fields(id, subject),
      message: `Envoi ${n} ${id}`,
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
    await waitUntilProofIsSolved(tab);
    await tab.getByRole("button", { name: "Envoyer" }).click();
    await expect(confirmation(tab)).toBeVisible(AFTER_ACTION);
  }
  await waitUntilProofIsSolved(fourth);
  await fourth.getByRole("button", { name: "Envoyer" }).click();
  await expect(fourth.locator("form").getByRole("alert")).toHaveText(
    RATE_LIMITED,
    AFTER_ACTION,
  );
  // Rien n'est perdu : la saisie reste dans le formulaire.
  await expect(fourth.getByLabel("Message", { exact: true })).toHaveValue(
    `Envoi 4 ${id}`,
  );
  await expect(fourth.getByLabel("Objet", { exact: true })).toHaveValue(
    subject,
  );

  const stored = await storedWithSubject(request, subject);
  expect(stored.map((message) => message.status)).toEqual([
    "non_lu",
    "non_lu",
    "non_lu",
  ]);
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

  test("the form is sent natively, the confirmation renders and the message is quarantined", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Sans JavaScript ${id}`;
    content.trackContactSubject(subject);

    await asVisitor(page, testInfo);
    await openContactPage(page);
    await expect(page.getByRole("button", { name: "Envoyer" })).toBeEnabled();
    await expect(page.locator("form[data-hydrated]")).toHaveCount(0);
    await fillContactForm(page, fields(id, subject));
    await sendWithoutJavaScript(page);
    // Le visiteur voit la meme confirmation qu'avec JavaScript.
    await expect(confirmation(page)).toBeVisible(AFTER_ACTION);

    // Sans preuve de travail : enregistre, mais en quarantaine, sans e-mail.
    const stored = await storedWithSubject(request, subject);
    expect(stored.map((message) => message.status)).toEqual(["indesirable"]);
    await expectNoMail(request, subject);
  });
});

test.describe("anti-spam", () => {
  test("clean message with a solved proof is kept unread and notified", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Propre ${id}`;
    content.trackContactSubject(subject);

    await submitWithJavaScript(page, testInfo, fields(id, subject));

    await expect
      .poll(
        async () =>
          (await mailsWithSubject(request, notificationSubject(subject)))
            .length,
        { message: "notifications reçues par Mailpit", timeout: 10_000 },
      )
      .toBe(1);
    await login(page, "owner");
    await expectMessageIn(page, subject, "Messages");
  });

  test("message with two links is quarantined without notification", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Deux liens ${id}`;
    content.trackContactSubject(subject);

    await submitWithJavaScript(
      page,
      testInfo,
      withTwoLinks(fields(id, subject), id),
    );

    // D'abord la ligne en quarantaine (le message est bien enregistre), puis
    // l'absence d'e-mail : un message perdu ne passe pas pour « sans e-mail ».
    await login(page, "owner");
    await expectMessageIn(page, subject, "Indésirables");
    await expectNoMail(request, subject);
  });

  test("message sent without JavaScript is in the Indésirables tab", async ({
    browser,
    page,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Sans script ${id}`;
    content.trackContactSubject(subject);

    const noScript = await browser.newContext({ javaScriptEnabled: false });
    try {
      const visitor = await noScript.newPage();
      await asVisitor(visitor, testInfo);
      await openContactPage(visitor);
      await fillContactForm(visitor, fields(id, subject));
      await sendWithoutJavaScript(visitor);
      await expect(confirmation(visitor)).toBeVisible(AFTER_ACTION);
    } finally {
      await noScript.close();
    }

    await login(page, "owner");
    await expectMessageIn(page, subject, "Indésirables");
  });

  test("owner recovers a quarantined message with « Ce n'est pas du spam »", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Faux positif ${id}`;
    content.trackContactSubject(subject);

    await submitWithJavaScript(
      page,
      testInfo,
      withTwoLinks(fields(id, subject), id),
    );

    await login(page, "owner");
    await openMessagesTab(page, "Indésirables");
    await messageRow(page, subject)
      .getByRole("link", { name: subject })
      .click();
    await expect(page).toHaveURL(/\/admin\/messages\/[0-9a-f-]{36}$/);
    const status = page.getByText(/^Statut :/);
    await expect(status).toHaveText("Statut : Indésirable");
    const notSpam = page.getByRole("button", { name: "Ce n'est pas du spam" });
    await expect(notSpam).toBeEnabled();
    await notSpam.click();
    await expect(status).toHaveText("Statut : Non lu", AFTER_ACTION);
    await expect(
      page.getByRole("button", { name: "Marquer comme indésirable" }),
    ).toBeVisible();

    expect(
      (await storedWithSubject(request, subject)).map((m) => m.status),
    ).toEqual(["non_lu"]);
    await expectMessageIn(page, subject, "Messages");
  });

  test("challenge unavailable: the form still sends and the message is quarantined", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Défi indisponible ${id}`;
    content.trackContactSubject(subject);
    const dialogs = recordDialogs(page);
    // Le relais du defi tombe : le widget passe en erreur, sans preuve.
    await page.route("**/contact/challenge", (route) =>
      route.fulfill({ status: 503, body: "indisponible" }),
    );

    await asVisitor(page, testInfo);
    await openContactForm(page);
    await expect.poll(() => widgetState(page), AFTER_ACTION).toBe("error");
    await fillContactForm(page, fields(id, subject));
    await sendWithoutProof(page);
    expect(dialogs, "aucune alerte du navigateur").toEqual([]);

    await login(page, "owner");
    await expectMessageIn(page, subject, "Indésirables");
    await expectNoMail(request, subject);
  });

  test("submit while the proof is still solving: not blocked, no alert, quarantined", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Preuve en cours ${id}`;
    content.trackContactSubject(subject);
    const dialogs = recordDialogs(page);
    // Le defi n'arrive qu'apres l'envoi : le widget reste « verifying ».
    let release: () => void = () => {};
    const delayed = new Promise<void>((resolve) => {
      release = resolve;
    });
    await page.route("**/contact/challenge", async (route) => {
      await Promise.race([
        delayed,
        new Promise((resolve) => setTimeout(resolve, 30_000)),
      ]);
      await route.fallback().catch(() => {});
    });

    try {
      await asVisitor(page, testInfo);
      await openContactForm(page);
      await expect
        .poll(() => widgetState(page), AFTER_ACTION)
        .toBe("verifying");
      await fillContactForm(page, fields(id, subject));
      await sendWithoutProof(page);
      expect(dialogs, "aucune alerte du navigateur").toEqual([]);
    } finally {
      release();
    }
    await page.unrouteAll({ behavior: "ignoreErrors" });

    await login(page, "owner");
    await expectMessageIn(page, subject, "Indésirables");
    await expectNoMail(request, subject);
  });

  test("after a refused submission, the corrected message gets a fresh proof and is kept", async ({
    page,
    request,
    content,
  }, testInfo) => {
    const id = unique(testInfo);
    const subject = `Correction ${id}`;
    content.trackContactSubject(subject);
    const values = fields(id, subject);

    await asVisitor(page, testInfo);
    await openContactForm(page);
    // Adresse acceptee par le navigateur (type="email"), refusee par l'API
    // (domaine sans point) : 422, champ signale.
    await fillContactForm(page, { ...values, email: `claire-${id}@e2e` });
    await waitUntilTokenIsOldEnough(page);
    await waitUntilProofIsSolved(page);
    const proof = page.locator('form input[name="altcha"]');
    const first = await proof.inputValue();
    await page.getByRole("button", { name: "Envoyer" }).click();
    const email = page.getByLabel("E-mail", { exact: true });
    await expect(page.locator("form").getByRole("alert")).toHaveText(
      "Corrigez les champs signalés.",
      AFTER_ACTION,
    );
    await expect(email).toHaveAttribute("aria-invalid", "true");
    await expect(email).toHaveAccessibleDescription("Adresse e-mail invalide.");

    // Apres l'envoi, le formulaire est reinitialise : le widget oublie sa
    // preuve et en resout une nouvelle (une preuve ne sert qu'une fois).
    await waitUntilProofIsSolved(page);
    await expect(proof, "nouvelle preuve apres le refus").not.toHaveValue(
      first,
      { timeout: 20_000 },
    );
    // Le visiteur corrige et renvoie.
    await email.fill(values.email);
    await send(page);
    await expect(confirmation(page)).toBeVisible(AFTER_ACTION);

    expect(
      (await storedWithSubject(request, subject)).map((m) => m.status),
    ).toEqual(["non_lu"]);
    await expect
      .poll(
        async () =>
          (await mailsWithSubject(request, notificationSubject(subject)))
            .length,
        { message: "notifications reçues par Mailpit", timeout: 10_000 },
      )
      .toBe(1);
  });
});
