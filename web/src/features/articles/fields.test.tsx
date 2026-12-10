// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { CoverField, type Cover } from "./CoverField";
import { MarkdownField } from "./MarkdownField";
import { renderPreview, uploadCover } from "./actions";

vi.mock("./actions", () => ({ renderPreview: vi.fn(), uploadCover: vi.fn() }));

afterEach(cleanup);

function CoverHarness({ initial }: Readonly<{ initial: Cover }>) {
  const [cover, setCover] = useState(initial);
  return (
    <form>
      <CoverField value={cover} onChange={setCover} />
      <output data-testid="cover-id">{cover.id}</output>
    </form>
  );
}

function pickFile(input: HTMLElement, file: File) {
  fireEvent.change(input, { target: { files: [file] } });
}

const png = new File([new Uint8Array([1, 2, 3])], "c.png", {
  type: "image/png",
});

describe("CoverField", () => {
  it("uploads the chosen file, shows the thumbnail and stores the media id", async () => {
    vi.mocked(uploadCover).mockResolvedValue({
      media: { id: "m1", url: "/media/abc.png" },
    });
    render(<CoverHarness initial={{ id: "", url: "" }} />);

    pickFile(screen.getByLabelText("Image de couverture"), png);

    expect(await screen.findByRole("img")).toHaveAttribute(
      "src",
      "/media/abc.png",
    );
    expect(screen.getByTestId("cover-id")).toHaveTextContent("m1");
    expect(document.querySelector('input[name="coverMediaId"]')).toHaveValue(
      "m1",
    );
    const sent = vi.mocked(uploadCover).mock.calls[0]?.[0];
    expect(sent?.get("file")).toBe(png);
    // Le fichier ne part jamais avec l'enregistrement de l'article.
    expect(screen.getByLabelText("Image de couverture")).not.toHaveAttribute(
      "name",
    );
  });

  it("maps an upload error to the field", async () => {
    vi.mocked(uploadCover).mockResolvedValue({
      error: "Format accepté : JPEG, PNG ou WebP.",
    });
    render(<CoverHarness initial={{ id: "", url: "" }} />);
    const input = screen.getByLabelText("Image de couverture");

    pickFile(input, png);

    const message = await screen.findByText(
      "Format accepté : JPEG, PNG ou WebP.",
    );
    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input.getAttribute("aria-describedby")).toContain(message.id);
    expect(screen.getByTestId("cover-id")).toBeEmptyDOMElement();
  });

  it("refuses more than 5 Mo under the field without calling the action", async () => {
    render(<CoverHarness initial={{ id: "", url: "" }} />);
    const input = screen.getByLabelText("Image de couverture");
    const big = new File([new Uint8Array(5 * 1024 * 1024 + 1)], "big.png", {
      type: "image/png",
    });

    pickFile(input, big);

    const message = await screen.findByText("5 Mo maximum.");
    expect(uploadCover).not.toHaveBeenCalled();
    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input.getAttribute("aria-describedby")).toContain(message.id);
    expect(message.parentElement).toHaveAttribute("aria-live", "polite");
  });

  it("hints at the accepted formats from the declared type", async () => {
    render(<CoverHarness initial={{ id: "", url: "" }} />);

    pickFile(
      screen.getByLabelText("Image de couverture"),
      new File(["<svg/>"], "x.svg", { type: "image/svg+xml" }),
    );

    expect(
      await screen.findByText("Format accepté : JPEG, PNG ou WebP."),
    ).toBeInTheDocument();
    expect(uploadCover).not.toHaveBeenCalled();
  });

  it("removes the image with « Retirer l'image »", () => {
    render(<CoverHarness initial={{ id: "m1", url: "/media/abc.png" }} />);
    expect(screen.getByRole("img")).toBeInTheDocument();

    fireEvent.click(screen.getByRole("button", { name: "Retirer l'image" }));

    expect(screen.queryByRole("img")).toBeNull();
    expect(screen.getByTestId("cover-id")).toBeEmptyDOMElement();
    expect(document.querySelector('input[name="coverMediaId"]')).toHaveValue(
      "",
    );
  });

  it("shows an API error passed by the form under the field", () => {
    render(
      <CoverField
        value={{ id: "", url: "" }}
        onChange={() => {}}
        error="Média introuvable."
      />,
    );
    expect(screen.getByLabelText("Image de couverture")).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    expect(screen.getByText("Média introuvable.")).toBeInTheDocument();
  });
});

function MarkdownHarness() {
  const [value, setValue] = useState("# Titre");
  return <MarkdownField value={value} onChange={setValue} />;
}

describe("MarkdownField", () => {
  it("switches to a preview rendered on the server", async () => {
    vi.mocked(renderPreview).mockResolvedValue(
      <h2 data-testid="rendered">Titre rendu</h2>,
    );
    render(<MarkdownHarness />);
    const write = screen.getByRole("tab", { name: "Écrire" });
    const preview = screen.getByRole("tab", { name: "Aperçu" });
    expect(screen.getByRole("tablist")).toBeInTheDocument();
    expect(write).toHaveAttribute("aria-selected", "true");

    fireEvent.click(preview);

    expect(preview).toHaveAttribute("aria-selected", "true");
    expect(renderPreview).toHaveBeenCalledWith("# Titre");
    expect(await screen.findByTestId("rendered")).toHaveTextContent(
      "Titre rendu",
    );
    expect(screen.getByRole("tabpanel")).toHaveAttribute(
      "aria-labelledby",
      preview.id,
    );
    // Le textarea reste dans le formulaire (masque) : le contenu part a l'enregistrement.
    expect(document.querySelector('textarea[name="body"]')).toHaveValue(
      "# Titre",
    );

    fireEvent.click(write);
    expect(screen.getByLabelText("Contenu (Markdown)")).toBeVisible();
  });

  it("ignores an outdated preview response", async () => {
    let resolveFirst: (node: React.ReactNode) => void = () => {};
    vi.mocked(renderPreview)
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveFirst = resolve;
          }),
      )
      .mockResolvedValueOnce(<p data-testid="rendered">Récent</p>);
    render(<MarkdownHarness />);
    const write = screen.getByRole("tab", { name: "Écrire" });
    const preview = screen.getByRole("tab", { name: "Aperçu" });

    fireEvent.click(preview);
    fireEvent.click(write);
    fireEvent.click(preview);
    // La premiere demande repond en dernier : sa reponse est ignoree.
    resolveFirst(<p data-testid="rendered">Ancien</p>);

    expect(await screen.findByTestId("rendered")).toHaveTextContent("Récent");
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(screen.getByTestId("rendered")).toHaveTextContent("Récent");
    expect(renderPreview).toHaveBeenCalledTimes(2);
  });

  it("supports arrow keys between tabs", () => {
    vi.mocked(renderPreview).mockResolvedValue(null);
    render(<MarkdownHarness />);
    const write = screen.getByRole("tab", { name: "Écrire" });

    fireEvent.keyDown(write, { key: "ArrowRight" });

    expect(screen.getByRole("tab", { name: "Aperçu" })).toHaveAttribute(
      "aria-selected",
      "true",
    );
  });

  it("says so when the preview cannot be rendered", async () => {
    vi.mocked(renderPreview).mockRejectedValue(new Error("down"));
    render(<MarkdownHarness />);

    fireEvent.click(screen.getByRole("tab", { name: "Aperçu" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Aperçu indisponible, réessayez.",
    );
  });
});
