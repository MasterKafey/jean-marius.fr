// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { getAgentCanPublish } from "@/features/articles/adminReads";
import { requireSession } from "@/features/auth/requireSession";
import {
  getAdminCaseStudy,
  listAdminCaseStudies,
} from "@/features/portfolio-admin/adminReads";
import {
  CASE_STUDY_ID as ID,
  caseStudyView,
  FULL_CONTENT,
} from "@/features/portfolio-admin/fixtures";
import CaseStudiesPage from "./page";
import EditCaseStudyPage from "./[id]/page";
import NewCaseStudyPage from "./nouveau/page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/articles/adminReads", () => ({
  getAgentCanPublish: vi.fn(),
}));
vi.mock("@/features/portfolio-admin/adminReads", () => ({
  listAdminCaseStudies: vi.fn(),
  getAdminCaseStudy: vi.fn(),
}));
vi.mock("@/features/portfolio-admin/CaseStudyForm", () => ({
  CaseStudyForm: (props: {
    role: string;
    caseStudy: { version: number } | null;
    initial: { title: string };
    initialMessage?: string;
  }) => (
    <form aria-label="étude de cas">
      {`${props.role} v${props.caseStudy?.version ?? "-"} ${props.initial.title} ${props.initialMessage ?? ""}`}
    </form>
  ),
}));
vi.mock("@/features/articles/PublicationActions", () => ({
  PublicationActions: (props: {
    resource: string;
    agentCanPublish: boolean;
    publishedAt: string;
  }) => (
    <form aria-label="actions">
      {`${props.resource} canPublish=${props.agentCanPublish} at=${props.publishedAt}`}
    </form>
  ),
}));

const summary = {
  id: ID,
  status: "published",
  scheduled: true,
  title: "Plateforme ArchiLAN",
  slug: "plateforme-archilan",
  publishedAt: "2027-01-05T09:00:00+01:00",
  updatedAt: "2026-12-10T09:00:00+01:00",
  hasPendingRevision: true,
} as const;

const view = caseStudyView({
  status: "published",
  version: 9,
  content: { ...FULL_CONTENT, title: "En ligne" },
  pendingRevision: {
    content: { ...FULL_CONTENT, title: "Révision" },
    authorRole: "agent",
    createdAt: "2026-12-10T09:00:00+01:00",
    changedFields: ["title"],
  },
  publishedAt: "2027-07-14T09:00:00+02:00",
});

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

beforeEach(() => {
  session("owner");
  vi.mocked(listAdminCaseStudies).mockResolvedValue([summary]);
  vi.mocked(getAdminCaseStudy).mockResolvedValue(view as never);
  vi.mocked(getAgentCanPublish).mockResolvedValue(false);
});
afterEach(cleanup);

describe("CaseStudiesPage", () => {
  it("lists the case studies with status, revision badge and « Nouvelle étude de cas »", async () => {
    render(await CaseStudiesPage({ searchParams: Promise.resolve({}) }));

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Réalisations",
    );
    expect(
      screen.getByRole("link", { name: "Plateforme ArchiLAN" }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}`);
    expect(screen.getByText("Programmé")).toBeInTheDocument();
    expect(
      screen.getByRole("link", {
        name: "Révision en attente : Plateforme ArchiLAN",
      }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}/revision`);
    expect(
      screen.getByRole("link", { name: "Nouvelle étude de cas" }),
    ).toHaveAttribute("href", "/admin/realisations/nouveau");
    expect(requireSession).toHaveBeenCalledWith("/admin/realisations");
  });

  it("filters by status with the article labels", async () => {
    render(
      await CaseStudiesPage({
        searchParams: Promise.resolve({ status: "in_review" }),
      }),
    );

    expect(listAdminCaseStudies).toHaveBeenCalledWith("tok", "in_review");
    const filters = screen.getByRole("navigation", {
      name: "Filtrer par statut",
    });
    expect(
      within(filters)
        .getAllByRole("link")
        .map((l) => [l.textContent, l.getAttribute("href")]),
    ).toEqual([
      ["Tous", "/admin/realisations"],
      ["Brouillon", "/admin/realisations?status=draft"],
      ["En relecture", "/admin/realisations?status=in_review"],
      ["Publié", "/admin/realisations?status=published"],
      ["Dépublié", "/admin/realisations?status=unpublished"],
    ]);
    expect(
      within(filters).getByRole("link", { name: "En relecture" }),
    ).toHaveAttribute("aria-current", "page");
  });

  it("says when there is no case study, alerts when the API fails", async () => {
    vi.mocked(listAdminCaseStudies).mockResolvedValue([]);
    render(await CaseStudiesPage({ searchParams: Promise.resolve({}) }));
    expect(screen.getByText("Aucune étude de cas.")).toBeInTheDocument();
    cleanup();

    vi.mocked(listAdminCaseStudies).mockResolvedValue(null);
    render(await CaseStudiesPage({ searchParams: Promise.resolve({}) }));
    expect(
      within(screen.getByRole("alert")).getByRole("link", {
        name: "Recharger",
      }),
    ).toHaveAttribute("href", "/admin/realisations");
  });

  it("confirms a deletion", async () => {
    render(
      await CaseStudiesPage({
        searchParams: Promise.resolve({ supprime: "1" }),
      }),
    );
    expect(screen.getByRole("status")).toHaveTextContent(
      "Étude de cas supprimée.",
    );
  });
});

describe("NewCaseStudyPage", () => {
  it("requires a session and renders an empty form", async () => {
    render(await NewCaseStudyPage());
    expect(requireSession).toHaveBeenCalledWith("/admin/realisations/nouveau");
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Nouvelle étude de cas",
    );
    expect(screen.getByLabelText("étude de cas")).toHaveTextContent("owner v-");
    expect(screen.queryByLabelText("actions")).toBeNull();
  });
});

describe("EditCaseStudyPage", () => {
  function params(search: Record<string, string> = {}) {
    return {
      params: Promise.resolve({ id: ID }),
      searchParams: Promise.resolve(search),
    };
  }

  it("renders the live content for Jean, with the case study actions", async () => {
    render(await EditCaseStudyPage(params({ cree: "1" })));

    expect(requireSession).toHaveBeenCalledWith(`/admin/realisations/${ID}`);
    expect(screen.getByLabelText("étude de cas")).toHaveTextContent(
      "owner v9 En ligne Étude de cas enregistrée.",
    );
    expect(screen.getByLabelText("actions")).toHaveTextContent(
      "case-studies canPublish=true at=2027-07-14T09:00",
    );
    expect(getAgentCanPublish).not.toHaveBeenCalled();
    expect(
      screen.getByRole("link", { name: "Voir la révision" }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}/revision`);
  });

  it("agent does not see Publier when setting is off: the setting reaches the actions", async () => {
    session("agent");
    render(await EditCaseStudyPage(params()));
    expect(getAgentCanPublish).toHaveBeenCalledWith("tok");
    expect(screen.getByLabelText("actions")).toHaveTextContent(
      "canPublish=false",
    );
    // L'agent edite la revision en attente.
    expect(screen.getByLabelText("étude de cas")).toHaveTextContent(
      "agent v9 Révision",
    );
  });

  it.each([
    ["validee", "Révision validée."],
    ["rejetee", "Révision rejetée."],
  ])("shows the decision flash (revision=%s)", async (flag, message) => {
    render(await EditCaseStudyPage(params({ revision: flag })));
    expect(screen.getByLabelText("étude de cas")).toHaveTextContent(message);
  });

  it("answers 404 for an unknown or malformed id", async () => {
    vi.mocked(getAdminCaseStudy).mockResolvedValue("not_found");
    await expect(EditCaseStudyPage(params())).rejects.toThrow("NEXT_NOT_FOUND");
    await expect(
      EditCaseStudyPage({
        params: Promise.resolve({ id: "nope" }),
        searchParams: Promise.resolve({}),
      }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalledTimes(2);
  });

  it("shows an alert instead of a stale form when the API fails", async () => {
    vi.mocked(getAdminCaseStudy).mockResolvedValue(null);
    render(await EditCaseStudyPage(params()));
    expect(screen.queryByLabelText("étude de cas")).toBeNull();
    expect(
      within(screen.getByRole("alert")).getByRole("link", {
        name: "Recharger",
      }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}`);
  });
});
