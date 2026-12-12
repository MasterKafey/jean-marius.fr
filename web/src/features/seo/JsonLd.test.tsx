// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { JsonLd } from "./JsonLd";

afterEach(cleanup);

describe("JsonLd", () => {
  it("échappe < et se relit à l'identique", () => {
    const title = 'Fin </script><b>x</b> "q"';
    const { container } = render(<JsonLd data={{ headline: title }} />);
    const script = container.querySelector(
      'script[type="application/ld+json"]',
    );
    expect(script).not.toBeNull();
    const text = script?.textContent ?? "";
    expect(text).not.toContain("</script>");
    expect(text).not.toContain("<");
    expect(JSON.parse(text).headline).toBe(title);
  });
});
