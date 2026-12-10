// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import AdminError from "./error";

afterEach(cleanup);

describe("AdminError", () => {
  it("shows the French title and calls reset on Réessayer", () => {
    const reset = vi.fn();
    render(<AdminError error={new Error("boom")} reset={reset} />);

    expect(screen.getByRole("alert")).toHaveTextContent(
      "Erreur serveur, réessayez.",
    );
    expect(reset).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole("button", { name: "Réessayer" }));

    expect(reset).toHaveBeenCalledTimes(1);
  });
});
