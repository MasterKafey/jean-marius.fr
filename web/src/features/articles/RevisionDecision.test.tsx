// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { runLifecycle } from "./actions";
import {
  CONFLICT_MESSAGE,
  INITIAL_LIFECYCLE_STATE,
  type LifecycleState,
} from "./messages";
import { RevisionDecision } from "./RevisionDecision";

vi.mock("./actions", () => ({ runLifecycle: vi.fn() }));

const ID = "0190a0b4-2f1e-7c3a-9b1d-5e6f7a8b9c0d";

function resolveWith(state: Partial<LifecycleState>) {
  vi.mocked(runLifecycle).mockResolvedValue({
    ...INITIAL_LIFECYCLE_STATE,
    ...state,
  });
}

beforeEach(() => resolveWith({}));
afterEach(cleanup);

describe("RevisionDecision", () => {
  it("offers Valider and Rejeter, disabled before hydration", () => {
    const html = renderToString(<RevisionDecision id={ID} version={8} />);
    expect(html).toContain("Valider la révision");
    expect(html).toContain("Rejeter la révision");
    expect(html.match(/disabled=""/g)).toHaveLength(2);
  });

  it.each([
    ["Valider la révision", "approve"],
    ["Rejeter la révision", "reject"],
  ])("%s posts the version this page rendered", async (name, intent) => {
    render(<RevisionDecision id={ID} version={8} />);

    fireEvent.click(screen.getByRole("button", { name }));

    await vi.waitFor(() => expect(runLifecycle).toHaveBeenCalledTimes(1));
    const data = vi.mocked(runLifecycle).mock.calls[0]?.[1] as FormData;
    expect(data.get("intent")).toBe(intent);
    expect(data.get("version")).toBe("8");
    expect(data.get("id")).toBe(ID);
  });

  it("409 on approve shows the reload message, once, with Recharger", async () => {
    resolveWith({ formError: CONFLICT_MESSAGE, conflict: true });
    render(<RevisionDecision id={ID} version={8} />);

    fireEvent.click(
      screen.getByRole("button", { name: "Valider la révision" }),
    );

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent(CONFLICT_MESSAGE);
    expect(screen.getByRole("link", { name: "Recharger" })).toHaveAttribute(
      "href",
      `/admin/articles/${ID}/revision`,
    );
    expect(runLifecycle).toHaveBeenCalledTimes(1);
  });
});
