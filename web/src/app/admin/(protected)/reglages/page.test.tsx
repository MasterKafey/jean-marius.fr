// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import { getSettings } from "@/features/settings/getSettings";
import SettingsPage from "./page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/settings/getSettings", () => ({ getSettings: vi.fn() }));
vi.mock("@/features/settings/SettingsForm", () => ({
  SettingsForm: (props: { agentCanPublish: boolean }) => (
    <form aria-label="réglages">{`agentCanPublish=${props.agentCanPublish}`}</form>
  ),
}));

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  });
}

beforeEach(() => {
  session("owner");
  vi.mocked(getSettings).mockResolvedValue({ agentCanPublish: true });
});
afterEach(cleanup);

describe("SettingsPage", () => {
  it("shows Jean the current setting", async () => {
    render(await SettingsPage());

    expect(requireSession).toHaveBeenCalledWith("/admin/reglages");
    expect(getSettings).toHaveBeenCalledWith("tok");
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Réglages",
    );
    expect(screen.getByRole("form", { name: "réglages" })).toHaveTextContent(
      "agentCanPublish=true",
    );
  });

  it("settings page hidden from agent: a 404, without reading the settings", async () => {
    session("agent");

    await expect(SettingsPage()).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalled();
    expect(getSettings).not.toHaveBeenCalled();
  });

  it("shows an alert with Recharger instead of a form when the read fails", async () => {
    vi.mocked(getSettings).mockResolvedValue(null);
    render(await SettingsPage());

    const alert = screen.getByRole("alert");
    expect(alert).toHaveTextContent(
      "Impossible de lire les réglages, réessayez.",
    );
    expect(
      within(alert).getByRole("link", { name: "Recharger" }),
    ).toHaveAttribute("href", "/admin/reglages");
    expect(screen.queryByRole("form")).toBeNull();
  });
});
