// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { ArticleCard } from "./ArticleCard";
import { CategoryFilter } from "./CategoryFilter";
import { Pagination } from "./Pagination";
import type { ArticleSummary } from "./getArticles";

afterEach(cleanup);

const article: ArticleSummary = {
  slug: "mon-article",
  title: "Mon article",
  description: "Une description.",
  category: { slug: "architecture", name: "Architecture" },
  cover: {
    url: "/media/0123456789abcdef0123456789abcdef.png",
    alt: "Un schema",
  },
  publishedAt: "2026-05-01T09:30:00+02:00",
  updatedAt: "2026-05-02T10:00:00+02:00",
};

describe("ArticleCard", () => {
  it("links the title inside an h2, with category, date and cover", () => {
    render(<ArticleCard article={article} />);
    const heading = screen.getByRole("heading", { level: 2 });
    expect(heading).toHaveTextContent("Mon article");
    expect(screen.getByRole("link", { name: "Mon article" })).toHaveAttribute(
      "href",
      "/articles/mon-article",
    );
    expect(screen.getByRole("link", { name: "Architecture" })).toHaveAttribute(
      "href",
      "/articles/categorie/architecture",
    );
    const time = screen.getByText("1er mai 2026");
    expect(time.tagName).toBe("TIME");
    expect(time).toHaveAttribute("datetime", "2026-05-01T09:30:00+02:00");
    expect(screen.getByText("Une description.")).toBeInTheDocument();
    const img = screen.getByRole("img", { name: "Un schema" });
    expect(img).toHaveAttribute(
      "src",
      "/media/0123456789abcdef0123456789abcdef.png",
    );
    expect(img).toHaveAttribute("loading", "lazy");
  });

  it("renders without a cover", () => {
    render(<ArticleCard article={{ ...article, cover: null }} />);
    expect(screen.queryByRole("img")).toBeNull();
  });

  it("renders no cover outside the site's media", () => {
    render(
      <ArticleCard
        article={{
          ...article,
          cover: { url: "javascript:alert(1)", alt: "Piège" },
        }}
      />,
    );
    expect(screen.queryByRole("img")).toBeNull();
  });
});

describe("Pagination", () => {
  const hrefFor = (n: number) => `/articles?page=${n}`;

  it("pagination marks current page", () => {
    render(<Pagination page={2} pageCount={3} hrefFor={hrefFor} />);
    const nav = screen.getByRole("navigation", { name: "Pagination" });
    expect(nav).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Page 2" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    expect(screen.getByRole("link", { name: "Page 1" })).not.toHaveAttribute(
      "aria-current",
    );
    expect(screen.getByRole("link", { name: "Page 3" })).toHaveAttribute(
      "href",
      "/articles?page=3",
    );
    expect(screen.getByRole("link", { name: "Précédent" })).toHaveAttribute(
      "href",
      "/articles?page=1",
    );
    expect(screen.getByRole("link", { name: "Suivant" })).toHaveAttribute(
      "href",
      "/articles?page=3",
    );
  });

  it("hides Précédent on the first page and Suivant on the last", () => {
    const { rerender } = render(
      <Pagination page={1} pageCount={2} hrefFor={hrefFor} />,
    );
    expect(screen.queryByRole("link", { name: "Précédent" })).toBeNull();
    rerender(<Pagination page={2} pageCount={2} hrefFor={hrefFor} />);
    expect(screen.queryByRole("link", { name: "Suivant" })).toBeNull();
  });

  it("is hidden when there is only one page", () => {
    const { container } = render(
      <Pagination page={1} pageCount={1} hrefFor={hrefFor} />,
    );
    expect(container).toBeEmptyDOMElement();
  });
});

describe("CategoryFilter", () => {
  const categories = [
    { slug: "architecture", name: "Architecture", articleCount: 4 },
    { slug: "ia", name: "IA", articleCount: 1 },
  ];

  it("links every category with its count and marks the current one", () => {
    render(<CategoryFilter categories={categories} current="ia" />);
    expect(screen.getByRole("link", { name: "Tous" })).toHaveAttribute(
      "href",
      "/articles",
    );
    expect(
      screen.getByRole("link", { name: "Architecture (4)" }),
    ).toHaveAttribute("href", "/articles/categorie/architecture");
    expect(screen.getByRole("link", { name: "IA (1)" })).toHaveAttribute(
      "aria-current",
      "page",
    );
  });

  it("renders nothing without categories", () => {
    const { container } = render(<CategoryFilter categories={[]} />);
    expect(container).toBeEmptyDOMElement();
  });
});
