// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  within,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  PublicationActions,
  type PublicationActionsProps,
} from "./PublicationActions";
import { runLifecycle } from "./actions";
import {
  CONFLICT_MESSAGE,
  FORBIDDEN_MESSAGE,
  INITIAL_LIFECYCLE_STATE,
  type LifecycleState,
} from "./messages";

vi.mock("./actions", () => ({ runLifecycle: vi.fn() }));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";

const props: PublicationActionsProps = {
  resource: "articles",
  id: ID,
  version: 5,
  status: "draft",
  role: "owner",
  agentCanPublish: false,
  publishedAt: "",
};

function renderActions(overrides: Partial<PublicationActionsProps> = {}) {
  return render(<PublicationActions {...props} {...overrides} />);
}

function buttonNames(): string[] {
  return screen.getAllByRole("button").map((b) => b.textContent ?? "");
}

function resolveWith(state: Partial<LifecycleState>) {
  vi.mocked(runLifecycle).mockResolvedValue({
    ...INITIAL_LIFECYCLE_STATE,
    ...state,
  });
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("PublicationActions (articles)", () => {
  it("agent does not see Publier when setting is off", () => {
    renderActions({ role: "agent", agentCanPublish: false });
    expect(screen.queryByRole("button", { name: "Publier" })).toBeNull();
    expect(screen.queryByLabelText("Date de publication")).toBeNull();
    expect(
      screen.getByRole("button", { name: "Envoyer en relecture" }),
    ).toBeInTheDocument();
  });

  it("agent sees Publier when Jean allows it, except on an unpublished article", () => {
    renderActions({
      role: "agent",
      agentCanPublish: true,
      status: "in_review",
    });
    expect(buttonNames()).toEqual(["Renvoyer en brouillon", "Publier"]);
    cleanup();
    renderActions({
      role: "agent",
      agentCanPublish: true,
      status: "unpublished",
    });
    expect(screen.queryByRole("button", { name: "Publier" })).toBeNull();
  });

  it("agent does not see Dépublier, Supprimer", () => {
    renderActions({ role: "agent", status: "published" });
    expect(screen.queryByRole("button", { name: "Dépublier" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Supprimer" })).toBeNull();
    cleanup();
    renderActions({ role: "agent", status: "draft" });
    expect(screen.queryByRole("button", { name: "Supprimer" })).toBeNull();
  });

  it("owner sees the actions allowed by the status", () => {
    renderActions({ status: "published" });
    expect(buttonNames()).toEqual(["Dépublier"]);
    cleanup();
    renderActions({ status: "draft" });
    expect(buttonNames()).toEqual([
      "Envoyer en relecture",
      "Publier",
      "Supprimer",
    ]);
  });

  it("sends the rendered version and the intent of the clicked button", async () => {
    renderActions({ publishedAt: "2027-07-14T09:00" });

    fireEvent.change(screen.getByLabelText("Date de publication"), {
      target: { value: "2027-07-15T10:30" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Publier" }));

    await vi.waitFor(() => expect(runLifecycle).toHaveBeenCalled());
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("intent")).toBe("publish");
    expect(data.get("version")).toBe("5");
    expect(data.get("id")).toBe(ID);
    expect(data.get("publishedAt")).toBe("2027-07-15T10:30");
  });

  it("Enter in the date field does not trigger the first action", () => {
    renderActions();
    const date = screen.getByLabelText("Date de publication");
    const enter = new KeyboardEvent("keydown", {
      key: "Enter",
      bubbles: true,
      cancelable: true,
    });

    date.dispatchEvent(enter);

    expect(enter.defaultPrevented).toBe(true);
  });

  it("the date field is a datetime-local in Paris time", () => {
    renderActions({ publishedAt: "2027-07-14T09:00" });
    const date = screen.getByLabelText("Date de publication");
    expect(date).toHaveAttribute("type", "datetime-local");
    expect(date).toHaveValue("2027-07-14T09:00");
  });

  it("asks for an inline confirmation before deleting, without a dialog", async () => {
    const confirm = vi.spyOn(window, "confirm");
    renderActions();

    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));

    expect(runLifecycle).not.toHaveBeenCalled();
    expect(confirm).not.toHaveBeenCalled();
    const confirmButton = screen.getByRole("button", {
      name: "Confirmer la suppression",
    });
    expect(screen.getByRole("button", { name: "Annuler" })).toBeInTheDocument();

    fireEvent.click(confirmButton);

    await vi.waitFor(() => expect(runLifecycle).toHaveBeenCalled());
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("intent")).toBe("delete");
    expect(data.get("version")).toBe("5");
  });

  it("cancelling the deletion brings back Supprimer", () => {
    renderActions();
    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    fireEvent.click(screen.getByRole("button", { name: "Annuler" }));
    expect(
      screen.queryByRole("button", { name: "Confirmer la suppression" }),
    ).toBeNull();
    expect(screen.getByRole("button", { name: "Supprimer" })).toBeEnabled();
  });

  it("409 shows the reload message", async () => {
    resolveWith({ conflict: true, formError: CONFLICT_MESSAGE });
    renderActions();

    fireEvent.click(
      screen.getByRole("button", { name: "Envoyer en relecture" }),
    );

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", `/admin/articles/${ID}`);
  });

  it("403 shows the owner-only message", async () => {
    resolveWith({ formError: FORBIDDEN_MESSAGE });
    renderActions();

    fireEvent.click(screen.getByRole("button", { name: "Publier" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
  });

  it("puts « Date invalide. » under the date field", async () => {
    resolveWith({ errors: { publishedAt: "Date invalide." } });
    renderActions();

    fireEvent.click(screen.getByRole("button", { name: "Publier" }));

    const message = await screen.findByText("Date invalide.");
    const date = screen.getByLabelText("Date de publication");
    expect(date).toHaveAttribute("aria-invalid", "true");
    expect(date.getAttribute("aria-describedby")).toContain(message.id);
  });

  it("disables the buttons before hydration", () => {
    const html = renderToString(<PublicationActions {...props} />);
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Publier<\/button>/);
  });

  it("renders nothing when no action is allowed", () => {
    const { container } = renderActions({ role: "agent", status: "published" });
    expect(container).toBeEmptyDOMElement();
  });

  it("keeps announcing the result once no action is left (agent publishes)", async () => {
    resolveWith({ message: "Article publié." });
    const agent = {
      role: "agent",
      agentCanPublish: true,
      status: "draft",
    } as const;
    const { rerender } = renderActions(agent);
    const status = screen.getByRole("status");

    fireEvent.click(screen.getByRole("button", { name: "Publier" }));
    await screen.findByText("Article publié.");
    // La page relue : publie, l'agent n'a plus aucune action.
    rerender(<PublicationActions {...props} {...agent} status="published" />);

    expect(screen.queryAllByRole("button")).toEqual([]);
    // Meme region (pas recreee) : le message reste lu et visible.
    expect(screen.getByRole("status")).toBe(status);
    expect(status).toHaveTextContent("Article publié.");
  });
});

describe("PublicationActions generalisation", () => {
  it("article actions unchanged after generalisation", async () => {
    renderActions();
    expect(buttonNames()).toEqual([
      "Envoyer en relecture",
      "Publier",
      "Supprimer",
    ]);
    expect(
      screen.getByText(/Une date future programme l.article\./),
    ).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Publier" }));

    await vi.waitFor(() => expect(runLifecycle).toHaveBeenCalled());
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("resource")).toBe("articles");
  });
});

describe("PublicationActions (case studies)", () => {
  const study = { resource: "case-studies" } as const;

  it("agent does not see Publier when setting is off", () => {
    renderActions({ ...study, role: "agent", agentCanPublish: false });
    expect(screen.queryByRole("button", { name: "Publier" })).toBeNull();
    expect(screen.queryByLabelText("Date de publication")).toBeNull();
    expect(
      screen.getByRole("button", { name: "Envoyer en relecture" }),
    ).toBeInTheDocument();
  });

  it("agent sees Publier when the setting allows it", () => {
    renderActions({
      ...study,
      role: "agent",
      agentCanPublish: true,
      status: "in_review",
    });
    expect(buttonNames()).toEqual(["Renvoyer en brouillon", "Publier"]);
  });

  it("speaks of the case study and sends its resource", async () => {
    renderActions(study);
    expect(
      screen.getByText(/Une date future programme l.étude de cas\./),
    ).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Publier" }));

    await vi.waitFor(() => expect(runLifecycle).toHaveBeenCalled());
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("resource")).toBe("case-studies");
    expect(data.get("id")).toBe(ID);
    expect(data.get("version")).toBe("5");
  });

  it("409 reloads the case study page", async () => {
    resolveWith({ conflict: true, formError: CONFLICT_MESSAGE });
    renderActions(study);

    fireEvent.click(
      screen.getByRole("button", { name: "Envoyer en relecture" }),
    );

    const alert = await screen.findByRole("alert");
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", `/admin/realisations/${ID}`);
  });

  it("confirms the deletion, then shows « utilisée sur une page »", async () => {
    resolveWith({
      formError: "Cette étude de cas est utilisée sur une page.",
    });
    renderActions(study);

    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    expect(runLifecycle).not.toHaveBeenCalled();
    fireEvent.click(
      screen.getByRole("button", { name: "Confirmer la suppression" }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Cette étude de cas est utilisée sur une page.",
    );
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("intent")).toBe("delete");
    expect(data.get("resource")).toBe("case-studies");
  });
});
