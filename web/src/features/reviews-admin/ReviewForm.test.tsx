// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { saveReview } from "./actions";
import { reviewContent, toReviewValues } from "./fields";
import { REVIEW_CONTENT, REVIEW_ID } from "./fixtures";
import { INITIAL_REVIEW_FORM_STATE, type ReviewFormState } from "./messages";
import { ReviewForm, type ReviewFormProps } from "./ReviewForm";

vi.mock("./actions", () => ({ saveReview: vi.fn() }));

const props: ReviewFormProps = {
  review: { id: REVIEW_ID, version: 3, selected: false },
  role: "owner",
  initial: toReviewValues(REVIEW_CONTENT),
};

function renderForm(overrides: Partial<ReviewFormProps> = {}) {
  return render(<ReviewForm {...props} {...overrides} />);
}

function resolveWith(state: Partial<ReviewFormState>) {
  vi.mocked(saveReview).mockResolvedValue({
    ...INITIAL_REVIEW_FORM_STATE,
    ...state,
  });
}

function save() {
  fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("ReviewForm", () => {
  it("shows every field with its exact label", () => {
    renderForm();
    for (const label of [
      "Texte",
      "Auteur",
      "Rôle de l'auteur",
      "Source",
      "Lien vers l'avis (https)",
      "Note (1 à 5)",
      "Date de réception",
    ]) {
      expect(screen.getByLabelText(label)).toBeInTheDocument();
    }
  });

  it("source lists only Malt, Codeur and LinkedIn; link is required", () => {
    renderForm();
    const source = screen.getByLabelText("Source");
    expect(
      Array.from(source.querySelectorAll("option")).map((o) => [
        o.value,
        o.textContent,
      ]),
    ).toEqual([
      ["malt", "Malt"],
      ["codeur", "Codeur"],
      ["linkedin", "LinkedIn"],
    ]);
    const link = screen.getByLabelText("Lien vers l'avis (https)");
    expect(link).toBeRequired();
    expect(link).toHaveAttribute("type", "url");
    expect(
      screen.getByText(
        "Lien complet vers l'avis sur la plateforme (pas de lien raccourci).",
      ),
    ).toBeVisible();
    expect(link).toHaveAccessibleDescription(
      "Lien complet vers l'avis sur la plateforme (pas de lien raccourci).",
    );
  });

  it("rating is an optional number from 1 to 5, date an optional date", () => {
    renderForm({ initial: { ...props.initial, rating: "", receivedOn: "" } });
    const rating = screen.getByLabelText("Note (1 à 5)");
    expect(rating).toHaveAttribute("type", "number");
    expect(rating).toHaveAttribute("min", "1");
    expect(rating).toHaveAttribute("max", "5");
    expect(rating).not.toBeRequired();
    expect(screen.getByLabelText("Date de réception")).toHaveAttribute(
      "type",
      "date",
    );
    expect(screen.getByLabelText("Date de réception")).not.toBeRequired();
  });

  it("disables the button before hydration and posts the form", () => {
    const html = renderToString(<ReviewForm {...props} />);
    expect(html).toMatch(/<form[^>]*method="post"/);
    expect(html).toMatch(/<button[^>]*disabled[^>]*>Enregistrer/);
  });

  it("sends the rendered version and the unchanged values (round trip)", async () => {
    renderForm();

    save();

    await vi.waitFor(() => expect(saveReview).toHaveBeenCalledTimes(1));
    const data = vi.mocked(saveReview).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe(REVIEW_ID);
    expect(data.get("version")).toBe("3");
    expect(reviewContent(data)).toEqual({
      text: REVIEW_CONTENT.text,
      author: REVIEW_CONTENT.author,
      authorRole: REVIEW_CONTENT.authorRole,
      source: REVIEW_CONTENT.source,
      sourceUrl: REVIEW_CONTENT.sourceUrl,
      rating: REVIEW_CONTENT.rating,
      receivedOn: REVIEW_CONTENT.receivedOn,
    });
  });

  it("shows the API message under the link and flags it", async () => {
    resolveWith({
      errors: { sourceUrl: "Le lien doit mener à l'avis sur Malt." },
      formError: "Corrigez les champs signalés.",
    });
    renderForm();

    save();

    const link = await screen.findByLabelText("Lien vers l'avis (https)");
    await vi.waitFor(() =>
      expect(link).toHaveAttribute("aria-invalid", "true"),
    );
    expect(link).toHaveAccessibleDescription(
      /Le lien doit mener à l'avis sur Malt\./,
    );
    expect(
      screen.getByText("Le lien doit mener à l'avis sur Malt."),
    ).toBeVisible();
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Corrigez les champs signalés.",
    );
  });

  it("shows a displayed review read-only to the agent", () => {
    renderForm({
      role: "agent",
      review: { id: REVIEW_ID, version: 3, selected: true },
    });
    expect(
      screen.getByText(
        "Cet avis est affiché sur le site : seul Jean peut le modifier. Retirez-le du site pour le reprendre.",
      ),
    ).toBeVisible();
    for (const field of ["text", "author", "sourceUrl", "source"]) {
      expect(document.querySelector(`[name="${field}"]`)).toBeDisabled();
    }
    expect(screen.queryByRole("button", { name: "Enregistrer" })).toBeNull();
  });

  it("keeps a displayed review editable for Jean", () => {
    renderForm({
      role: "owner",
      review: { id: REVIEW_ID, version: 3, selected: true },
    });
    expect(document.querySelector('[name="author"]')).toBeEnabled();
    expect(
      screen.getByRole("button", { name: "Enregistrer" }),
    ).toBeInTheDocument();
  });

  it("restarts from the saved review and announces it", async () => {
    resolveWith({
      message: "Avis enregistré.",
      review: {
        version: 4,
        selected: false,
        values: { ...props.initial, author: "Claire M." },
      },
    });
    renderForm();

    save();

    expect(await screen.findByText("Avis enregistré.")).toBeVisible();
    expect(screen.getByLabelText("Auteur")).toHaveValue("Claire M.");
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await vi.waitFor(() => expect(saveReview).toHaveBeenCalledTimes(2));
    const data = vi.mocked(saveReview).mock.calls[1]?.[1] as FormData;
    expect(data.get("version")).toBe("4");
  });

  it("keeps a creation form without id or version", async () => {
    renderForm({ review: null, initial: { ...props.initial, text: "" } });
    save();
    await vi.waitFor(() => expect(saveReview).toHaveBeenCalledTimes(1));
    const data = vi.mocked(saveReview).mock.calls[0]?.[1] as FormData;
    expect(data.get("id")).toBe("");
    expect(data.get("version")).toBe("");
  });
});
