// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { Markdown } from "./Markdown";
import { isExternalUrl, safeLinkUrl } from "./markdownUrls";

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
      '<img src="x" onerror="alert(1)">\n\n![ok](/media/0123456789abcdef0123456789abcdef.png)',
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
    const c = html(`[x](<${url}>)`);
    // Le texte du lien est toujours rendu : le test ne peut pas etre vide.
    expect(c.textContent).toContain("x");
    // Soit plus d'ancre, soit une ancre dont la cible, resolue comme le fait un
    // navigateur (le parseur Markdown encode deja les espaces : `%20java...`
    // est un chemin relatif), reste sur http(s) : jamais un schema dangereux.
    for (const a of Array.from(c.querySelectorAll("a"))) {
      const resolved = new URL(
        a.getAttribute("href") ?? "",
        "https://site.test",
      );
      expect(["https:", "http:", "mailto:"]).toContain(resolved.protocol);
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

  it("renders the site /media images, lazy and with alt", () => {
    const c = html(
      "![Schema](/media/0123456789abcdef0123456789abcdef.webp) ![Local](/media/0123456789abcdef0123456789abcdef.png)",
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

  it("Markdown drops external image", () => {
    const c = html(
      "![Schema](https://cdn.test/a.png)\n\n[![Lien](https://cdn.test/b.png)](https://cdn.test)\n\n![Ref][r]\n\n[r]: https://cdn.test/c.png",
    );
    expect(c.querySelector("img")).toBeNull();
    expect(c.innerHTML).not.toContain("cdn.test/a.png");
    expect(c.innerHTML).not.toContain("cdn.test/b.png");
    expect(c.innerHTML).not.toContain("cdn.test/c.png");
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

  it("maps h1 to h2 and keeps the other levels, so the page keeps a single h1", () => {
    const c = html("# a\n\n## b\n\n### c\n\n#### d\n\n##### e\n\n###### f");
    expect(c.querySelector("h1")).toBeNull();
    const tags = Array.from(c.querySelectorAll("h2,h3,h4,h5,h6")).map(
      (h) => h.tagName,
    );
    expect(tags).toEqual(["H2", "H2", "H3", "H4", "H5", "H6"]);
  });

  it("starts headings at h3 with headingBase 3, footnotes included", () => {
    const c = render(
      <Markdown
        headingBase={3}
        source={"# a\n\n## b\n\n### c\n\n#### d\n\nTexte[^1]\n\n[^1]: La note."}
      />,
    ).container;
    expect(c.querySelector("h1, h2")).toBeNull();
    const tags = Array.from(c.querySelectorAll("h3,h4,h5,h6")).map(
      (h) => h.tagName,
    );
    expect(tags).toEqual(["H3", "H3", "H3", "H4", "H3"]);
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

  it("treats backslash host tricks as external links", () => {
    const hosts = ["jean-marius.fr"];
    for (const url of [
      "/\\evil.test",
      "\\\\evil.test",
      "\\/evil.test",
      "//evil.test",
    ]) {
      expect(isExternalUrl(url, hosts), url).toBe(true);
    }
    expect(isExternalUrl("/articles/x", hosts)).toBe(false);
    expect(
      isExternalUrl("https://www.jean-marius.fr/x", ["www.jean-marius.fr"]),
    ).toBe(false);
  });

  it("safeLinkUrl empties every dangerous scheme variant", () => {
    for (const url of [
      "javascript:alert(1)",
      " JaVaScRiPt:alert(1)",
      "java\tscript:alert(1)",
      "java\nscript:alert(1)",
      "\u0001javascript:x",
      "data:text/html,x",
      "vbscript:x",
      "file:///etc/passwd",
    ]) {
      expect(safeLinkUrl(url), url).toBe("");
    }
    expect(safeLinkUrl("https://ok.test")).toBe("https://ok.test");
  });

  it("keeps GFM footnotes accessible, in French", () => {
    const c = html("Texte[^1]\n\n[^1]: La note.");
    expect(c.querySelector("section[data-footnotes] h2")).toHaveTextContent(
      "Notes",
    );
    const ref = c.querySelector("a[data-footnote-ref]");
    expect(ref).toHaveAttribute("id");
    expect(ref).toHaveAttribute("aria-describedby");
    const back = c.querySelector("a[data-footnote-backref]");
    expect(back).toHaveAttribute("aria-label", "Retour à la référence 1");
    expect(back).not.toHaveAttribute("target");
  });
});
