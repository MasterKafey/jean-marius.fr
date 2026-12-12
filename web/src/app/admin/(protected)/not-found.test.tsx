// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import AdminNotFound from "./not-found";

afterEach(cleanup);

describe("AdminNotFound", () => {
  it("renders admin text only: no main, no public site chrome", () => {
    const { container } = render(<AdminNotFound />);

    expect(container.querySelector("main")).toBeNull();
    expect(container.querySelector("#contenu")).toBeNull();
    expect(container.querySelector(".site-header")).toBeNull();
    expect(container.querySelector("header")).toBeNull();
    expect(container.querySelector("footer")).toBeNull();
    expect(
      screen.getByRole("heading", { level: 1, name: "Page introuvable" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Retour à l'administration" }),
    ).toHaveAttribute("href", "/admin");
  });
});
