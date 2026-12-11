// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { DeleteReview } from "./DeleteReview";
import { deleteReview, setSelection } from "./actions";
import { REVIEW_ID } from "./fixtures";
import {
  INITIAL_DELETE_STATE,
  INITIAL_SELECTION_STATE,
  type DeleteState,
  type SelectionState,
} from "./messages";
import { SelectionToggle } from "./SelectionToggle";

vi.mock("./actions", () => ({
  setSelection: vi.fn(),
  deleteReview: vi.fn(),
}));

function selection(state: Partial<SelectionState>) {
  vi.mocked(setSelection).mockResolvedValue({
    ...INITIAL_SELECTION_STATE,
    ...state,
  });
}

beforeEach(() => selection({}));
afterEach(cleanup);

describe("SelectionToggle", () => {
  it("toggle shows immediate message", async () => {
    selection({
      message: "Avis affiché sur le site.",
      review: { version: 4, selected: true },
    });
    render(
      <SelectionToggle
        id={REVIEW_ID}
        version={3}
        selected={false}
        role="owner"
      />,
    );

    fireEvent.click(
      screen.getByRole("button", { name: "Afficher sur le site" }),
    );

    expect(await screen.findByText("Avis affiché sur le site.")).toBeVisible();
    expect(screen.getByRole("status")).toHaveTextContent(
      "Avis affiché sur le site.",
    );
    const data = vi.mocked(setSelection).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe(REVIEW_ID);
    expect(data.get("version")).toBe("3");
    expect(data.get("intent")).toBe("select");
    // L'etat suit la reponse : l'avis est affiche, le bouton propose de le retirer.
    expect(await screen.findByText("Affiché")).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Retirer du site" }),
    ).toBeInTheDocument();
  });

  it("sends the version returned by the previous toggle", async () => {
    selection({
      message: "Avis affiché sur le site.",
      review: { version: 4, selected: true },
    });
    render(
      <SelectionToggle
        id={REVIEW_ID}
        version={3}
        selected={false}
        role="owner"
      />,
    );
    fireEvent.click(
      screen.getByRole("button", { name: "Afficher sur le site" }),
    );
    fireEvent.click(
      await screen.findByRole("button", { name: "Retirer du site" }),
    );

    await vi.waitFor(() => expect(setSelection).toHaveBeenCalledTimes(2));
    const data = vi.mocked(setSelection).mock.calls[1]?.[1] as FormData;
    expect(data.get("version")).toBe("4");
    expect(data.get("intent")).toBe("unselect");
  });

  it("select button hidden from agent, remove button shown", () => {
    const { rerender } = render(
      <SelectionToggle
        id={REVIEW_ID}
        version={3}
        selected={false}
        role="agent"
      />,
    );
    expect(screen.getByText("Masqué")).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Afficher sur le site" }),
    ).toBeNull();

    rerender(
      <SelectionToggle id={REVIEW_ID} version={3} selected role="agent" />,
    );
    expect(screen.getByText("Affiché")).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Retirer du site" }),
    ).toBeInTheDocument();
  });

  it("shows the reload message on a stale version", async () => {
    selection({
      formError: "Le contenu a été modifié entre-temps. Rechargez la page.",
      conflict: true,
    });
    render(
      <SelectionToggle id={REVIEW_ID} version={3} selected role="owner" />,
    );

    fireEvent.click(screen.getByRole("button", { name: "Retirer du site" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Le contenu a été modifié entre-temps. Rechargez la page.",
    );
    expect(screen.getByRole("link", { name: "Recharger" })).toBeInTheDocument();
  });
});

describe("DeleteReview", () => {
  function deletion(state: Partial<DeleteState>) {
    vi.mocked(deleteReview).mockResolvedValue({
      ...INITIAL_DELETE_STATE,
      ...state,
    });
  }

  it("delete hidden from agent", () => {
    render(<DeleteReview id={REVIEW_ID} role="agent" />);
    expect(screen.queryByRole("button", { name: "Supprimer" })).toBeNull();
  });

  it("asks for an inline confirmation before deleting", async () => {
    deletion({});
    render(<DeleteReview id={REVIEW_ID} role="owner" />);

    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    expect(deleteReview).not.toHaveBeenCalled();
    expect(screen.getByText("La suppression est définitive.")).toBeVisible();

    fireEvent.click(
      screen.getByRole("button", { name: "Confirmer la suppression" }),
    );
    await vi.waitFor(() => expect(deleteReview).toHaveBeenCalledTimes(1));
    const data = vi.mocked(deleteReview).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe(REVIEW_ID);
  });

  it("cancels the confirmation", () => {
    render(<DeleteReview id={REVIEW_ID} role="owner" />);
    fireEvent.click(screen.getByRole("button", { name: "Supprimer" }));
    fireEvent.click(screen.getByRole("button", { name: "Annuler" }));
    expect(
      screen.queryByRole("button", { name: "Confirmer la suppression" }),
    ).toBeNull();
    expect(screen.getByRole("button", { name: "Supprimer" })).toBeVisible();
  });
});
