// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { Markdown } from "./Markdown";

afterEach(cleanup);

function html(source: string): HTMLElement {
  return render(<Markdown source={source} />).container;
}

describe("Markdown", () => {
  it("renders <script> as text, never as an element", () => {
    const c = html(
      "avant <script>alert(1)</script> apres\n\n<script>x()</script>",
    );
    expect(c.querySelector("script")).toBeNull();
    expect(c.innerHTML).not.toContain("<script");
  });

  it("never interprets raw HTML elements or attributes", () => {
    const c = html(
      '<div onclick="x()" style="color:red">bloc</div>\n\n<iframe src="https://evil.test"></iframe>\n\n<a href="https://x.test" onclick="y()">brut</a>',
    );
    expect(c.querySelector("iframe")).toBeNull();
    expect(c.querySelector("[onclick]")).toBeNull();
    expect(c.querySelector("[style]")).toBeNull();
  });

  it("strips img onerror", () => {
    const c = html(
      '<img src="x" onerror="alert(1)">\n\n![ok](https://x.test/a.png)',
    );
    expect(c.querySelector("[onerror]")).toBeNull();
    expect(c.querySelectorAll("img")).toHaveLength(1);
  });

  it("drops javascript: and data: links", () => {
    const c = html(
      "[a](javascript:alert(1)) [b](data:text/html;base64,PHNjcmlwdD4=) [c](https://ok.test)",
    );
    const hrefs = Array.from(c.querySelectorAll("a")).map((a) =>
      a.getAttribute("href"),
    );
    expect(hrefs).not.toContain("javascript:alert(1)");
    expect(c.innerHTML.toLowerCase()).not.toContain("javascript:");
    expect(c.innerHTML.toLowerCase()).not.toContain("data:text");
    expect(hrefs).toContain("https://ok.test");
  });

  it.each([
    ["javascript:alert(1)"],
    [" JaVaScRiPt:alert(1)"],
    ["JAVASCRIPT:alert(1)"],
    ["java\tscript:alert(1)"],
    ["java&#x09;script:alert(1)"],
    ["java&#10;script:alert(1)"],
    ["&#106;avascript:alert(1)"],
    ["jav&#x61;script:alert(1)"],
    ["\u0001javascript:alert(1)"],
    ["data:text/html,<b>x</b>"],
    ["DATA:text/html;base64,AAAA"],
    ["vbscript:msgbox(1)"],
    ["file:///etc/passwd"],
    ["ftp://x.test/f"],
    ["tel:+33123"],
    ["blob:https://x.test/uuid"],
  ])("neutralises the link scheme %j", (url) => {
    const c = html(`<${url.replaceAll(" ", "%20")}>\n\n[x](<${url}>)`);
    for (const a of Array.from(c.querySelectorAll("a"))) {
      const href = (a.getAttribute("href") ?? "").replace(
        /[\s\u0000-\u001f]/g,
        "",
      );
      expect(href).not.toMatch(
        /^(javascript|data|vbscript|file|ftp|tel|blob):/i,
      );
    }
  });

  it.each([
    ["https://ok.test/a", "https://ok.test/a"],
    ["http://ok.test/a", "http://ok.test/a"],
    ["mailto:jean@ok.test", "mailto:jean@ok.test"],
    ["/articles/x", "/articles/x"],
    ["#ancre", "#ancre"],
    ["./relatif", "./relatif"],
    ["relatif/sans-protocole", "relatif/sans-protocole"],
  ])("keeps the allowed link %s", (url, expected) => {
    const c = html(`[x](${url})`);
    expect(c.querySelector("a")).toHaveAttribute("href", expected);
  });

  it("drops an img with a javascript: or data: src", () => {
    const c = html(
      "![a](javascript:alert(1)) ![b](data:image/svg+xml;base64,AAAA) ![c](http://insecure.test/x.png) ![d](/autre/chemin.png)",
    );
    expect(c.querySelectorAll("img[src]")).toHaveLength(0);
    expect(c.innerHTML.toLowerCase()).not.toContain("javascript:");
  });

  it("allows only https and same-origin /media images, lazy and with alt", () => {
    const c = html(
      "![Schema](https://cdn.test/a.png) ![Local](/media/0123456789abcdef0123456789abcdef.png)",
    );
    const imgs = c.querySelectorAll("img");
    expect(imgs).toHaveLength(2);
    expect(imgs[0]).toHaveAttribute("alt", "Schema");
    expect(imgs[0]).toHaveAttribute("loading", "lazy");
    expect(imgs[1]).toHaveAttribute(
      "src",
      "/media/0123456789abcdef0123456789abcdef.png",
    );
  });

  it("refuses a protocol-relative image", () => {
    const c = html("![x](//evil.test/a.png)");
    expect(c.querySelector("img[src]")).toBeNull();
  });

  it("adds noopener to external links", () => {
    const a = html("[x](https://ailleurs.test/p)").querySelector("a");
    expect(a).toHaveAttribute("rel", "noopener noreferrer");
    expect(a).toHaveAttribute("target", "_blank");
  });

  it("treats a protocol-relative link as external", () => {
    const a = html("[x](//ailleurs.test/p)").querySelector("a");
    expect(a).toHaveAttribute("rel", "noopener noreferrer");
  });

  it("gives an internal link neither target nor rel", () => {
    const c = html(
      "[a](/articles/x) [b](#ancre) [c](https://jean-marius.fr/articles/y) [d](mailto:a@b.test)",
    );
    for (const a of Array.from(c.querySelectorAll("a"))) {
      expect(a).not.toHaveAttribute("target");
      expect(a).not.toHaveAttribute("rel");
    }
  });

  it("shifts headings so the page keeps a single h1", () => {
    const c = html("# a\n\n## b\n\n### c\n\n#### d\n\n##### e\n\n###### f");
    expect(c.querySelector("h1")).toBeNull();
    const tags = Array.from(c.querySelectorAll("h2,h3,h4,h5,h6")).map(
      (h) => h.tagName,
    );
    expect(tags).toEqual(["H2", "H3", "H4", "H5", "H6", "H6"]);
  });

  it("highlights fenced code and keeps it scrollable by keyboard", () => {
    const c = html("```ts\nconst a: number = 1;\n```");
    expect(c.querySelector("pre")).toHaveAttribute("tabindex", "0");
    expect(c.querySelector(".hljs-keyword")).not.toBeNull();
  });

  it("does not throw on an unknown code language", () => {
    const c = html("```nonexistent\nfoo\n```");
    expect(c.querySelector("pre code")).toHaveTextContent("foo");
  });

  it("renders GFM tables inside a scrolling wrapper", () => {
    const c = html("| a | b |\n|---|---|\n| 1 | 2 |");
    expect(c.querySelector("table")).not.toBeNull();
    expect(c.querySelector("table")?.parentElement?.className).toMatch(
      /table/i,
    );
  });
});
