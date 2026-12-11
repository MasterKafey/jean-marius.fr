import { test as base } from "@playwright/test";
import { apiToken, deleteArticle } from "./helpers";

export { expect } from "@playwright/test";

type Fixtures = {
  /**
   * Articles crees par le test, retires a la fin (reussite ou echec) : la base
   * d'une stack reutilisee reste bornee, et les articles publies « maintenant »
   * ne s'accumulent pas en tete de /articles.
   */
  createdArticles: { track(id: string): void };
};

export const test = base.extend<Fixtures>({
  createdArticles: async ({ request }, provide) => {
    const ids: string[] = [];
    await provide({ track: (id) => void ids.push(id) });
    if (ids.length === 0) {
      return;
    }
    const token = await apiToken(request, "owner");
    for (const id of ids) {
      await deleteArticle(request, token, id);
    }
  },
});
