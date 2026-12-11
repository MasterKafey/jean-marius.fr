// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminPage,
  listCaseStudyOptions,
} from "@/features/pages-admin/adminReads";
import EditPagePage from "./page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/pages-admin/adminReads", () => ({
  getAdminPage: vi.fn(),
  listCaseStudyOptions: vi.fn(),
}));
vi.mock("@/lib/ClearFlash", () => ({ ClearFlash: () => null }));
vi.mock("@/features/pages-admin/BlockEditor", () => ({
  BlockEditor: (props: {
    version: number;
    content: { description: string };
    role: string;
    initialMessage?: string;
  }) => (
    <p data-testid="editor">
      {`v${props.version} ${props.role} ${props.content.description} ${props.initialMessage ?? ""}`}
    </p>
  ),
}));

const live = { seoTitle: null, description: "En ligne", blocks: [] };
const proposed = { seoTitle: null, description: "Proposée", blocks: [] };

function view(pendingRevision: unknown = null) {
  return {
    key: "offre",
    label: "Offre",
    version: 3,
    content: live,
    pendingRevision,
    updatedAt: "2026-12-10T09:30:00+01:00",
  };
}

const pending = {
  content: proposed,
  authorRole: "agent",
  createdAt: "2026-12-10T09:30:00+01:00",
  changedFields: ["description"],
};

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

async function renderPage(key = "offre", revision?: string) {
  return render(
    await EditPagePage({
      params: Promise.resolve({ key }),
      searchParams: Promise.resolve(revision ? { revision } : {}),
    }),
  );
}

beforeEach(() => {
  session("owner");
  vi.mocked(getAdminPage).mockResolvedValue(view() as never);
  vi.mocked(listCaseStudyOptions).mockResolvedValue([]);
});
afterEach(cleanup);

describe("EditPagePage", () => {
  it("gives Jean the live content and the version of the same read", async () => {
    await renderPage();
    expect(requireSession).toHaveBeenCalledWith("/admin/pages/offre");
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Offre",
    );
    expect(screen.getByTestId("editor")).toHaveTextContent("v3 owner En ligne");
  });

  it("gives the agent the pending revision, with a link to it", async () => {
    session("agent");
    vi.mocked(getAdminPage).mockResolvedValue(view(pending) as never);
    await renderPage();
    expect(screen.getByTestId("editor")).toHaveTextContent("v3 agent Proposée");
    expect(
      screen.getByRole("link", { name: "Voir la révision" }),
    ).toHaveAttribute("href", "/admin/pages/offre/revision");
  });

  it("announces the decision on the revision after the redirect", async () => {
    await renderPage("offre", "validee");
    expect(screen.getByTestId("editor")).toHaveTextContent("Révision validée.");
  });

  it("is a 404 for an unknown key; an alert when the page cannot be read", async () => {
    await expect(renderPage("nope")).rejects.toThrow("NEXT_NOT_FOUND");
    vi.mocked(getAdminPage).mockResolvedValue(null);
    await renderPage();
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire la page, réessayez.",
    );
    expect(screen.queryByTestId("editor")).toBeNull();
  });
});
