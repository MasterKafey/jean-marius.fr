// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { changeMessageStatus, deleteMessage } from "./actions";
import { DeleteMessage } from "./DeleteMessage";
import { MESSAGE_ID } from "./fixtures";
import { INITIAL_STATE } from "./labels";
import { StatusActions } from "./StatusActions";

vi.mock("./actions", () => ({
  changeMessageStatus: vi.fn(),
  deleteMessage: vi.fn(),
}));

beforeEach(() => {
  vi.mocked(changeMessageStatus).mockReset();
  vi.mocked(deleteMessage).mockReset();
  vi.mocked(deleteMessage).mockResolvedValue(INITIAL_STATE);
});
afterEach(cleanup);

describe("StatusActions", () => {
  it("offers only the other statuses", () => {
    render(<StatusActions id={MESSAGE_ID} status="lu" />);
    expect(screen.getByText("Lu")).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Marquer comme non lu" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Marquer comme traité" }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: "Marquer comme lu" }),
    ).toBeNull();
  });

  it("offers 'Marquer comme indésirable' once on a normal message", () => {
    render(<StatusActions id={MESSAGE_ID} status="non_lu" />);
    expect(
      screen.getAllByRole("button", { name: "Marquer comme indésirable" }),
    ).toHaveLength(1);
    expect(
      screen.queryByRole("button", { name: "Ce n'est pas du spam" }),
    ).toBeNull();
  });

  it("offers only 'Ce n'est pas du spam' on a spam message", async () => {
    vi.mocked(changeMessageStatus).mockResolvedValue({
      ...INITIAL_STATE,
      message: "Statut mis à jour : Non lu.",
      status: "non_lu",
    });
    render(<StatusActions id={MESSAGE_ID} status="indesirable" />);
    expect(screen.getByText("Indésirable")).toBeInTheDocument();
    expect(screen.getAllByRole("button")).toHaveLength(1);
    fireEvent.click(
      screen.getByRole("button", { name: "Ce n'est pas du spam" }),
    );
    await screen.findByText("Statut mis à jour : Non lu.");
    const data = vi.mocked(changeMessageStatus).mock.calls[0]?.[1] as FormData;
    expect(data.get("status")).toBe("non_lu");
  });

  it("shows the status returned by the API and updates the buttons", async () => {
    vi.mocked(changeMessageStatus).mockResolvedValue({
      ...INITIAL_STATE,
      message: "Statut mis à jour : Traité.",
      status: "traite",
    });
    render(<StatusActions id={MESSAGE_ID} status="non_lu" />);

    fireEvent.click(
      screen.getByRole("button", { name: "Marquer comme traité" }),
    );

    expect(
      await screen.findByText("Statut mis à jour : Traité."),
    ).toBeVisible();
    expect(screen.getByText("Traité")).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: "Marquer comme traité" }),
    ).toBeNull();
    const data = vi.mocked(changeMessageStatus).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe(MESSAGE_ID);
    expect(data.get("status")).toBe("traite");
  });

  it("shows the API failure in an alert", async () => {
    vi.mocked(changeMessageStatus).mockResolvedValue({
      ...INITIAL_STATE,
      formError: "Action réservée au compte de Jean.",
    });
    render(<StatusActions id={MESSAGE_ID} status="non_lu" />);
    fireEvent.click(screen.getByRole("button", { name: "Marquer comme lu" }));
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
    expect(screen.getByText("Non lu")).toBeInTheDocument();
  });
});

describe("DeleteMessage", () => {
  it("confirms before deleting", async () => {
    render(<DeleteMessage id={MESSAGE_ID} />);

    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    expect(deleteMessage).not.toHaveBeenCalled();
    expect(
      screen.getByRole("button", { name: "Confirmer la suppression" }),
    ).toHaveFocus();

    fireEvent.click(screen.getByRole("button", { name: "Annuler" }));
    expect(deleteMessage).not.toHaveBeenCalled();
    expect(screen.getByRole("button", { name: "Supprimer" })).toHaveFocus();

    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    fireEvent.click(
      screen.getByRole("button", { name: "Confirmer la suppression" }),
    );
    await vi.waitFor(() => expect(deleteMessage).toHaveBeenCalledTimes(1));
    const data = vi.mocked(deleteMessage).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe(MESSAGE_ID);
  });

  it("shows the failure in an alert", async () => {
    vi.mocked(deleteMessage).mockResolvedValue({
      ...INITIAL_STATE,
      formError: "Ce message n'existe plus.",
    });
    render(<DeleteMessage id={MESSAGE_ID} />);
    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    fireEvent.click(
      screen.getByRole("button", { name: "Confirmer la suppression" }),
    );
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Ce message n'existe plus.",
    );
  });
});
