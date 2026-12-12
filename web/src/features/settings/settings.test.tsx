// @vitest-environment jsdom
import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { renderToString } from "react-dom/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { saveSettings } from "./actions";
import { SettingsForm } from "./SettingsForm";

vi.mock("./actions", () => ({ saveSettings: vi.fn() }));

beforeEach(() => {
  vi.mocked(saveSettings).mockResolvedValue({ ok: true, formError: null });
});
afterEach(cleanup);

describe("SettingsForm", () => {
  it("shows the checkbox with its help text, pre-filled", () => {
    render(<SettingsForm agentCanPublish={true} />);

    const box = screen.getByRole("checkbox", {
      name: "L'agent peut publier directement",
    });
    expect(box).toBeChecked();
    const help = screen.getByText(
      "Les articles déjà en ligne restent soumis à votre validation : l'agent ne peut que proposer des révisions.",
    );
    expect(box.getAttribute("aria-describedby")).toBe(help.id);
  });

  it("Enregistrer is disabled before hydration", () => {
    const html = renderToString(<SettingsForm agentCanPublish={false} />);
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Enregistrer/);
  });

  it("saves the checkbox and confirms « Réglage enregistré. »", async () => {
    render(<SettingsForm agentCanPublish={false} />);

    const box = screen.getByRole("checkbox");
    fireEvent.click(box);
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Réglage enregistré.",
      ),
    );
    const data = vi.mocked(saveSettings).mock.calls[0]?.[1] as FormData;
    expect(data.get("agentCanPublish")).toBe("on");
    expect(box).toBeChecked();
  });

  it("clears « Réglage enregistré. » once the checkbox changes again", async () => {
    render(<SettingsForm agentCanPublish={false} />);

    fireEvent.click(screen.getByRole("checkbox"));
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));
    await waitFor(() =>
      expect(screen.getByRole("status")).toHaveTextContent(
        "Réglage enregistré.",
      ),
    );

    fireEvent.click(screen.getByRole("checkbox"));
    expect(screen.getByRole("status")).toHaveTextContent("");
  });

  it("shows a failure in an alert and keeps the choice", async () => {
    vi.mocked(saveSettings).mockResolvedValue({
      ok: false,
      formError: "Action réservée au compte de Jean.",
    });
    render(<SettingsForm agentCanPublish={true} />);

    fireEvent.click(screen.getByRole("checkbox"));
    fireEvent.click(screen.getByRole("button", { name: "Enregistrer" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
    expect(screen.getByRole("checkbox")).not.toBeChecked();
  });
});
