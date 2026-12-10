// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { renderToString } from "react-dom/server";
import { ClearFlash } from "./ClearFlash";
import { FlashStatus } from "./FlashStatus";

describe("FlashStatus", () => {
  it("renders an empty status on the server, then the text after mount (so it is announced)", () => {
    const html = renderToString(
      <FlashStatus message="Article supprimé." params={["supprime"]} />,
    );
    expect(html).toMatch(/<p role="status" aria-live="polite"><\/p>/);

    window.history.replaceState(null, "", "/admin/articles?supprime=1");
    const { getByRole } = render(
      <FlashStatus message="Article supprimé." params={["supprime"]} />,
    );
    expect(getByRole("status")).toHaveTextContent("Article supprimé.");
    expect(window.location.search).toBe("");
  });
});

afterEach(() => {
  cleanup();
  window.history.replaceState(null, "", "/");
});

describe("ClearFlash", () => {
  it("flash not re-shown on reload: the flag leaves the URL once shown", () => {
    window.history.replaceState(
      null,
      "",
      "/admin/articles/abc?revision=validee&cree=1&autre=2#x",
    );

    render(<ClearFlash params={["revision", "cree"]} />);

    // Un rechargement repart de cette URL : plus de drapeau, plus de message.
    expect(window.location.pathname).toBe("/admin/articles/abc");
    expect(window.location.search).toBe("?autre=2");
    expect(window.location.hash).toBe("#x");
  });

  it("leaves the history alone when there is no flag", () => {
    window.history.replaceState(null, "", "/admin/articles?status=draft");
    const spy = vi.spyOn(window.history, "replaceState");

    render(<ClearFlash params={["supprime"]} />);

    expect(spy).not.toHaveBeenCalled();
    expect(window.location.search).toBe("?status=draft");
  });
});
