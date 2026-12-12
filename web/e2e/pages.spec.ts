import { expect, test } from "./fixtures";
import {
  editorStatus,
  HOME,
  IMAGE_REFUSED,
  openBlock,
  openPageEditor,
  sectionTitles,
} from "./content";
import { AFTER_ACTION, login, switchTo, unique } from "./helpers";

// Chaque test remet les pages qu'il touche dans l'etat seme (fixture
// `content`) : l'accueil reste celui de la maquette pour les autres tests,
// l'autre projet et Lighthouse.

test("agent edits a home block and moves it; public home is unchanged until owner approves", async ({
  page,
  content,
}, testInfo) => {
  await content.keepPage("accueil");
  const title = `${HOME.how} ${unique(testInfo)}`;

  await login(page, "agent");
  await openPageEditor(page, "accueil");
  const block = await openBlock(page, `4. Étapes — ${HOME.how}`);
  await block.getByLabel("Titre", { exact: true }).fill(title);
  // « Monter » envoie toute la page, titre modifie compris.
  await page
    .getByRole("button", { name: `Monter : 4. Étapes — ${HOME.how}` })
    .click();
  await expect(editorStatus(page)).toHaveText(
    "Modification enregistrée comme révision : Jean doit la valider.",
    AFTER_ACTION,
  );
  // L'agent continue sur sa revision : bloc renomme, un rang plus haut.
  await expect(
    page.locator("summary", { hasText: `3. Étapes — ${title}` }),
  ).toBeVisible();

  // L'accueil public ne change pas tant que Jean n'a pas valide.
  await page.goto("/");
  await expect(
    page.getByRole("heading", { level: 2, name: HOME.how, exact: true }),
  ).toBeVisible();
  await expect(page.getByRole("heading", { name: title })).toHaveCount(0);
  expect((await sectionTitles(page)).slice(0, 3)).toEqual([
    HOME.message,
    HOME.proof,
    HOME.how,
  ]);

  await switchTo(page, "owner");
  await page.goto("/admin/pages/accueil");
  await page.getByRole("link", { name: "Voir la révision" }).click();
  await expect(
    page.getByRole("heading", { level: 1, name: "Révision en attente" }),
  ).toBeVisible();
  await expect(page.getByText("Proposée par l'agent")).toBeVisible();
  await page.getByRole("button", { name: "Valider la révision" }).click();
  await expect(page).toHaveURL(/\/admin\/pages\/accueil(\?|$)/, AFTER_ACTION);
  await expect(editorStatus(page)).toHaveText(
    "Révision validée.",
    AFTER_ACTION,
  );

  await page.goto("/");
  await expect(
    page.getByRole("heading", { level: 2, name: title }),
  ).toBeVisible();
  expect((await sectionTitles(page)).slice(0, 3)).toEqual([
    HOME.message,
    title,
    HOME.proof,
  ]);
});

test("owner edits a page block directly and it appears on /", async ({
  page,
  content,
}, testInfo) => {
  await content.keepPage("accueil");
  const title = `${HOME.references} ${unique(testInfo)}`;

  await login(page, "owner");
  await openPageEditor(page, "accueil");
  const block = await openBlock(page, `5. Références — ${HOME.references}`);
  await block.getByLabel("Titre", { exact: true }).fill(title);
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();
  await expect(editorStatus(page)).toHaveText(
    "Page enregistrée.",
    AFTER_ACTION,
  );

  // Aucune revision : l'accueil public change tout de suite.
  await page.goto("/");
  await expect(
    page.getByRole("heading", { level: 2, name: title }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", {
      level: 2,
      name: HOME.references,
      exact: true,
    }),
  ).toHaveCount(0);
});

test("external image in a rich text block is refused with the French message", async ({
  page,
  content,
}) => {
  await content.keepPage("offre");

  await login(page, "owner");
  await openPageEditor(page, "offre");
  const blocks = page.locator("form[data-hydrated] details");
  const before = await blocks.count();

  await page.getByLabel("Type de bloc").selectOption({ label: "Texte libre" });
  await page.getByRole("button", { name: "Ajouter un bloc" }).click();
  // Bloc vide refuse (texte obligatoire), mais garde dans l'editeur.
  await expect(blocks).toHaveCount(before + 1, AFTER_ACTION);
  const added = blocks.last();
  await expect(added).toHaveAttribute("open", "", AFTER_ACTION);

  await added
    .getByLabel("Texte (Markdown)")
    .fill("Un schéma :\n\n![Schéma](https://example.com/schema.png)");
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();
  await expect(added.getByText(IMAGE_REFUSED, { exact: true })).toBeVisible(
    AFTER_ACTION,
  );

  // Rien n'a ete enregistre.
  await openPageEditor(page, "offre");
  await expect(blocks).toHaveCount(before);
  await page.goto("/offre");
  await expect(page.getByRole("img", { name: "Schéma" })).toHaveCount(0);
});
