// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminReview,
  listAdminReviews,
} from "@/features/reviews-admin/adminReads";
import {
  REVIEW_CONTENT,
  REVIEW_ID as ID,
  reviewView,
} from "@/features/reviews-admin/fixtures";
import ReviewsPage from "./page";
import EditReviewPage from "./[id]/page";
import NewReviewPage from "./nouveau/page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/reviews-admin/adminReads", () => ({
  listAdminReviews: vi.fn(),
  getAdminReview: vi.fn(),
}));
vi.mock("@/features/reviews-admin/ReviewForm", () => ({
  ReviewForm: (props: {
    role: string;
    review: { version: number; selected: boolean } | null;
    initial: { author: string };
    initialMessage?: string;
  }) => (
    <form aria-label="avis">
      {`${props.role} v${props.review?.version ?? "-"} sel=${props.review?.selected ?? "-"} ${props.initial.author} ${props.initialMessage ?? ""}`}
    </form>
  ),
}));
vi.mock("@/features/reviews-admin/SelectionToggle", () => ({
  SelectionToggle: (props: {
    role: string;
    version: number;
    selected: boolean;
  }) => (
    <div data-testid="toggle">
      {`${props.role} v${props.version} selected=${props.selected}`}
    </div>
  ),
}));
vi.mock("@/features/reviews-admin/DeleteReview", () => ({
  DeleteReview: (props: { role: string }) =>
    props.role === "owner" ? <button type="button">Supprimer</button> : null,
}));

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

const long = `${"mot ".repeat(60)}fin`;

beforeEach(() => {
  session("owner");
  vi.mocked(listAdminReviews).mockResolvedValue([
    reviewView(),
    reviewView({
      id: "1c9f6a3e-5c1d-4e2a-9f47-1a2b3c4d5e6f",
      selected: true,
      content: {
        ...REVIEW_CONTENT,
        text: long,
        author: "Paul Durand",
        source: "linkedin",
      },
    }),
  ]);
  vi.mocked(getAdminReview).mockResolvedValue(reviewView({ version: 7 }));
});
afterEach(cleanup);

describe("ReviewsPage", () => {
  it("lists text (truncated), author, source and state with an edit link", async () => {
    render(await ReviewsPage({ searchParams: Promise.resolve({}) }));

    expect(screen.getByRole("heading", { name: "Avis" })).toBeVisible();
    expect(screen.getByRole("link", { name: "Nouvel avis" })).toHaveAttribute(
      "href",
      "/admin/avis/nouveau",
    );
    const rows = screen.getAllByRole("row").slice(1);
    expect(rows).toHaveLength(2);
    const first = within(rows[0] as HTMLElement);
    expect(first.getByText(REVIEW_CONTENT.text)).toBeVisible();
    expect(first.getByText("Claire Martin")).toBeVisible();
    expect(first.getByText("Malt")).toBeVisible();
    expect(
      first.getByRole("link", { name: "Modifier l'avis de Claire Martin" }),
    ).toHaveAttribute("href", `/admin/avis/${ID}`);

    const second = within(rows[1] as HTMLElement);
    expect(second.getByText(`${"mot ".repeat(39)}mot…`)).toBeVisible();
    expect(second.getByText("LinkedIn")).toBeVisible();
  });

  it("gives every row its toggle with the role and the read version", async () => {
    session("agent");
    render(await ReviewsPage({ searchParams: Promise.resolve({}) }));

    const toggles = screen.getAllByTestId("toggle");
    expect(toggles.map((t) => t.textContent)).toEqual([
      "agent v3 selected=false",
      "agent v3 selected=true",
    ]);
  });

  it("announces the deletion flash after the redirect", async () => {
    render(
      await ReviewsPage({ searchParams: Promise.resolve({ supprime: "1" }) }),
    );
    expect(screen.getByRole("status")).toBeInTheDocument();
  });

  it("says when there is no review", async () => {
    vi.mocked(listAdminReviews).mockResolvedValue([]);
    render(await ReviewsPage({ searchParams: Promise.resolve({}) }));
    expect(screen.getByText("Aucun avis.")).toBeVisible();
  });

  it("shows a reload alert when the read fails", async () => {
    vi.mocked(listAdminReviews).mockResolvedValue(null);
    render(await ReviewsPage({ searchParams: Promise.resolve({}) }));
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire les avis, réessayez.",
    );
    expect(screen.getByRole("link", { name: "Recharger" })).toHaveAttribute(
      "href",
      "/admin/avis",
    );
  });
});

describe("EditReviewPage", () => {
  const params = Promise.resolve({ id: ID });

  it("renders the form with the read version and the toggle", async () => {
    render(await EditReviewPage({ params, searchParams: Promise.resolve({}) }));

    expect(screen.getByRole("form", { name: "avis" })).toHaveTextContent(
      "owner v7 sel=false Claire Martin",
    );
    expect(screen.getByTestId("toggle")).toHaveTextContent(
      "owner v7 selected=false",
    );
    expect(screen.getByRole("button", { name: "Supprimer" })).toBeVisible();
  });

  it("hides « Supprimer » from the agent", async () => {
    session("agent");
    render(await EditReviewPage({ params, searchParams: Promise.resolve({}) }));
    expect(screen.queryByRole("button", { name: "Supprimer" })).toBeNull();
  });

  it("passes the creation flash to the form", async () => {
    render(
      await EditReviewPage({
        params,
        searchParams: Promise.resolve({ cree: "1" }),
      }),
    );
    expect(screen.getByRole("form", { name: "avis" })).toHaveTextContent(
      "Avis enregistré.",
    );
  });

  it("answers 404 for a missing review or a malformed id", async () => {
    vi.mocked(getAdminReview).mockResolvedValue("not_found");
    await expect(
      EditReviewPage({ params, searchParams: Promise.resolve({}) }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
    await expect(
      EditReviewPage({
        params: Promise.resolve({ id: "nope" }),
        searchParams: Promise.resolve({}),
      }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalledTimes(2);
  });

  it("shows no form when the read fails", async () => {
    vi.mocked(getAdminReview).mockResolvedValue(null);
    render(await EditReviewPage({ params, searchParams: Promise.resolve({}) }));
    expect(screen.queryByRole("form", { name: "avis" })).toBeNull();
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire l'avis, réessayez.",
    );
  });
});

describe("NewReviewPage", () => {
  it("renders an empty creation form", async () => {
    render(await NewReviewPage());
    expect(screen.getByRole("heading", { name: "Nouvel avis" })).toBeVisible();
    expect(screen.getByRole("form", { name: "avis" })).toHaveTextContent(
      "owner v-",
    );
  });
});
