// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { renderPreview } from "@/features/articles/actions";
import { requireSession } from "@/features/auth/requireSession";
import { getAdminCaseStudy } from "@/features/portfolio-admin/adminReads";
import {
  CASE_STUDY_ID as ID,
  caseStudyView,
  FULL_CONTENT,
} from "@/features/portfolio-admin/fixtures";
import CaseStudyRevisionPage from "./page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/portfolio-admin/adminReads", () => ({
  getAdminCaseStudy: vi.fn(),
}));
vi.mock("@/features/articles/actions", () => ({
  renderPreview: vi.fn(async (source: string) => (
    <p data-testid="preview">{`rendu: ${source}`}</p>
  )),
}));
vi.mock("@/features/articles/RevisionDecision", () => ({
  RevisionDecision: (props: {
    version: number;
    fields: Record<string, string>;
    reloadHref: string;
  }) => (
    <form aria-label="décision">
      {`v${props.version} ${JSON.stringify(props.fields)} ${props.reloadHref}`}
    </form>
  ),
}));

const view = caseStudyView({
  status: "published",
  version: 9,
  pendingRevision: {
    content: {
      ...FULL_CONTENT,
      title: "Titre proposé",
      figures: [{ ...FULL_CONTENT.figures[0]!, value: 90 }],
    },
    authorRole: "agent",
    createdAt: "2026-12-10T09:30:00+01:00",
    changedFields: ["figures", "title"],
  },
});

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

const params = { params: Promise.resolve({ id: ID }) };

beforeEach(() => {
  session("owner");
  vi.mocked(getAdminCaseStudy).mockResolvedValue(view as never);
});
afterEach(cleanup);

describe("CaseStudyRevisionPage", () => {
  it("compares the revision field by field with the case study labels", async () => {
    render(await CaseStudyRevisionPage(params));

    expect(requireSession).toHaveBeenCalledWith(
      `/admin/realisations/${ID}/revision`,
    );
    expect(screen.getByText(/Proposée par l'agent/)).toBeInTheDocument();
    const changed = screen
      .getAllByRole("heading", { level: 3 })
      .map((h) => h.textContent);
    expect(changed).toEqual(["Titre", "Chiffres"]);
    expect(screen.getByText(/Champs inchangés \(12\)/)).toBeInTheDocument();
    expect(screen.getByTestId("preview")).toBeInTheDocument();
    expect(renderPreview).toHaveBeenCalledWith(FULL_CONTENT.body);
  });

  it("lets Jean decide on this case study, with the rendered version", async () => {
    render(await CaseStudyRevisionPage(params));
    expect(screen.getByLabelText("décision")).toHaveTextContent(
      `v9 {"id":"${ID}","resource":"case-studies"} /admin/realisations/${ID}/revision`,
    );
  });

  it("is read-only for the agent", async () => {
    session("agent");
    render(await CaseStudyRevisionPage(params));
    expect(screen.queryByLabelText("décision")).toBeNull();
    expect(
      screen.getByText("Seul Jean peut valider ou rejeter cette révision."),
    ).toBeInTheDocument();
  });

  it("warns when the live case study changed after the revision", async () => {
    render(await CaseStudyRevisionPage(params));
    expect(
      screen.queryByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeNull();
    cleanup();

    vi.mocked(getAdminCaseStudy).mockResolvedValue({
      ...view,
      updatedAt: "2026-12-11T08:00:00+01:00",
    } as never);
    render(await CaseStudyRevisionPage(params));
    expect(
      screen.getByText(
        "Le contenu en ligne a changé depuis cette révision : l'approuver remplacera ces changements.",
      ),
    ).toBeVisible();
  });

  it("says when there is no pending revision", async () => {
    vi.mocked(getAdminCaseStudy).mockResolvedValue(
      caseStudyView({ pendingRevision: null }) as never,
    );
    render(await CaseStudyRevisionPage(params));
    expect(screen.getByText("Aucune révision en attente.")).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Retour à l'étude de cas" }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}`);
  });

  it("alerts instead of deciding on a failed read", async () => {
    vi.mocked(getAdminCaseStudy).mockResolvedValue(null);
    render(await CaseStudyRevisionPage(params));
    expect(
      within(screen.getByRole("alert")).getByRole("link", {
        name: "Recharger",
      }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}/revision`);
  });
});
