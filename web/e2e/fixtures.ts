import { test as base } from "@playwright/test";
import {
  deleteCaseStudy,
  deleteContactMessages,
  deleteReview,
  readPage,
  restorePage,
  type PageContent,
  type PageKey,
} from "./content";
import { apiToken, deleteArticle } from "./helpers";

export { expect } from "@playwright/test";

type Fixtures = {
  /**
   * Articles crees par le test, retires a la fin (reussite ou echec) : la base
   * d'une stack reutilisee reste bornee, et les articles publies « maintenant »
   * ne s'accumulent pas en tete de /articles.
   */
  createdArticles: { track(id: string): void };
  /**
   * Pages, etudes de cas et avis touches par le test, remis en etat a la fin
   * (reussite ou echec) : les pages d'abord (une etude de cas citee par une
   * page ne se supprime pas), puis les etudes de cas et les avis crees. Les
   * autres tests, les deux projets et Lighthouse retrouvent le contenu seme.
   * Les messages de contact envoyes par le test (reperes par leur objet,
   * unique) sont supprimes aussi : la liste de l'admin reste bornee.
   */
  content: {
    /** Lit la page maintenant, pour la remettre dans cet etat a la fin. */
    keepPage(key: PageKey): Promise<void>;
    trackCaseStudy(id: string): void;
    trackReview(id: string): void;
    /** Objet (unique) des messages de contact que le test envoie. */
    trackContactSubject(subject: string): void;
  };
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

  content: async ({ request }, provide) => {
    const pages = new Map<PageKey, PageContent>();
    const caseStudies: string[] = [];
    const reviews: string[] = [];
    const contactSubjects: string[] = [];
    await provide({
      keepPage: async (key) => {
        if (!pages.has(key)) {
          const token = await apiToken(request, "owner");
          pages.set(key, (await readPage(request, token, key)).content);
        }
      },
      trackCaseStudy: (id) => void caseStudies.push(id),
      trackReview: (id) => void reviews.push(id),
      trackContactSubject: (subject) => void contactSubjects.push(subject),
    });
    const tracked =
      pages.size + caseStudies.length + reviews.length + contactSubjects.length;
    if (tracked === 0) {
      return;
    }
    for (const [key, content] of pages) {
      await restorePage(request, key, content);
    }
    const token = await apiToken(request, "owner");
    for (const id of caseStudies) {
      await deleteCaseStudy(request, token, id);
    }
    for (const id of reviews) {
      await deleteReview(request, token, id);
    }
    for (const subject of contactSubjects) {
      await deleteContactMessages(request, token, subject);
    }
  },
});
