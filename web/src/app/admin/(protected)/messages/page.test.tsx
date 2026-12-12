// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { notFound } from "next/navigation";
import { requireSession } from "@/features/auth/requireSession";
import {
  getContactMessage,
  listContactMessages,
} from "@/features/messages-admin/adminReads";
import {
  MESSAGE_ID as ID,
  messageView,
} from "@/features/messages-admin/fixtures";
import MessagesPage from "./page";
import MessagePage from "./[id]/page";

vi.mock("next/navigation", () => ({
  notFound: vi.fn(() => {
    throw new Error("NEXT_NOT_FOUND");
  }),
}));
vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/messages-admin/adminReads", () => ({
  listContactMessages: vi.fn(),
  getContactMessage: vi.fn(),
}));
vi.mock("@/features/messages-admin/StatusActions", () => ({
  StatusActions: (props: { status: string }) => (
    <div>{`statut ${props.status}`}</div>
  ),
}));
vi.mock("@/features/messages-admin/DeleteMessage", () => ({
  DeleteMessage: () => <button type="button">Supprimer</button>,
}));

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "x@example.test",
  } as never);
}

const noParams = Promise.resolve({});

beforeEach(() => {
  session("owner");
  vi.mocked(notFound).mockClear();
});
afterEach(cleanup);

describe("messages list page", () => {
  it("lists status text, name, subject and Paris date in API order", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([
      messageView({ subject: "Premier", status: "non_lu" }),
      messageView({
        id: "b",
        name: "Paul",
        subject: "Second",
        status: "traite",
        receivedAt: "2026-07-01T12:00:00Z",
      }),
    ]);
    render(await MessagesPage({ searchParams: noParams }));

    const rows = screen.getAllByRole("row").slice(1);
    expect(rows).toHaveLength(2);
    expect(within(rows[0]!).getByText("Non lu")).toBeInTheDocument();
    expect(
      within(rows[0]!).getByText("12/12/2026 à 14:05"),
    ).toBeInTheDocument();
    expect(
      within(rows[0]!).getByRole("link", { name: "Premier" }),
    ).toHaveAttribute("href", `/admin/messages/${ID}`);
    expect(within(rows[1]!).getByText("Traité")).toBeInTheDocument();
    expect(
      within(rows[1]!).getByText("01/07/2026 à 14:00"),
    ).toBeInTheDocument();
  });

  it("agent visiting /admin/messages gets the owner-only message", async () => {
    session("agent");
    vi.mocked(listContactMessages).mockResolvedValue("forbidden");
    render(await MessagesPage({ searchParams: noParams }));

    expect(screen.getByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
    expect(screen.queryByRole("table")).toBeNull();
  });

  it("shows a retry alert when the read fails", async () => {
    vi.mocked(listContactMessages).mockResolvedValue(null);
    render(await MessagesPage({ searchParams: noParams }));
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Impossible de lire les messages",
    );
  });

  it("says when there is no message", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([]);
    render(await MessagesPage({ searchParams: noParams }));
    expect(screen.getByText("Aucun message.")).toBeInTheDocument();
  });
});

describe("messages tabs", () => {
  function tab(name: string) {
    return screen.getByRole("link", { name });
  }

  it("shows two real links, Messages current by default", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([]);
    render(await MessagesPage({ searchParams: noParams }));
    expect(tab("Messages")).toHaveAttribute("href", "/admin/messages");
    expect(tab("Messages")).toHaveAttribute("aria-current", "page");
    expect(tab("Indésirables")).toHaveAttribute(
      "href",
      "/admin/messages?statut=indesirable",
    );
    expect(tab("Indésirables")).not.toHaveAttribute("aria-current");
    expect(listContactMessages).toHaveBeenLastCalledWith("tok", undefined);
  });

  it("lists only spam on the Indésirables tab", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([
      messageView({ status: "indesirable" }),
    ]);
    render(
      await MessagesPage({
        searchParams: Promise.resolve({ statut: "indesirable" }),
      }),
    );
    expect(listContactMessages).toHaveBeenLastCalledWith("tok", "indesirable");
    expect(tab("Indésirables")).toHaveAttribute("aria-current", "page");
    expect(tab("Messages")).not.toHaveAttribute("aria-current");
    expect(screen.getByText("Indésirable")).toBeInTheDocument();
  });

  it("falls back to Messages on an unknown statut, never forwarded", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([]);
    render(
      await MessagesPage({
        searchParams: Promise.resolve({ statut: "lu" }),
      }),
    );
    expect(listContactMessages).toHaveBeenLastCalledWith("tok", undefined);
    expect(tab("Messages")).toHaveAttribute("aria-current", "page");
  });

  it("says when there is no spam", async () => {
    vi.mocked(listContactMessages).mockResolvedValue([]);
    render(
      await MessagesPage({
        searchParams: Promise.resolve({ statut: "indesirable" }),
      }),
    );
    expect(screen.getByText("Aucun message indésirable.")).toBeInTheDocument();
  });

  it("keeps the owner-only message for the agent on the spam tab", async () => {
    session("agent");
    vi.mocked(listContactMessages).mockResolvedValue("forbidden");
    render(
      await MessagesPage({
        searchParams: Promise.resolve({ statut: "indesirable" }),
      }),
    );
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
  });
});

describe("message page", () => {
  const params = Promise.resolve({ id: ID });

  it("renders the message as text, not HTML", async () => {
    vi.mocked(getContactMessage).mockResolvedValue(
      messageView({
        message: "<b>x</b>\n<script>alert(1)</script>\nligne 3",
        subject: "Objet <i>y</i>",
      }),
    );
    const { container } = render(await MessagePage({ params }));

    expect(container.querySelector("b, script, i")).toBeNull();
    const body = screen.getByText(/<b>x<\/b>/);
    expect(body.textContent).toBe(
      "<b>x</b>\n<script>alert(1)</script>\nligne 3",
    );
    expect(screen.getByText("Objet <i>y</i>")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Répondre" })).toHaveAttribute(
      "href",
      "mailto:claire@example.com?subject=Re%3A%20Objet%20%3Ci%3Ey%3C%2Fi%3E",
    );
    expect(screen.getByText("12/12/2026 à 14:05")).toBeInTheDocument();
    expect(screen.getByText("statut non_lu")).toBeInTheDocument();
  });

  it("shows not found for a deleted message", async () => {
    vi.mocked(getContactMessage).mockResolvedValue("not_found");
    await expect(MessagePage({ params })).rejects.toThrow("NEXT_NOT_FOUND");
    expect(notFound).toHaveBeenCalled();
  });

  it("shows not found for a malformed id without calling the API", async () => {
    await expect(
      MessagePage({ params: Promise.resolve({ id: "nope" }) }),
    ).rejects.toThrow("NEXT_NOT_FOUND");
    expect(getContactMessage).not.toHaveBeenCalled();
  });

  it("shows the owner-only message to the agent", async () => {
    session("agent");
    vi.mocked(getContactMessage).mockResolvedValue("forbidden");
    render(await MessagePage({ params }));
    expect(screen.getByRole("alert")).toHaveTextContent(
      "Action réservée au compte de Jean.",
    );
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("shows a reload alert when the read fails", async () => {
    vi.mocked(getContactMessage).mockResolvedValue(null);
    render(await MessagePage({ params }));
    expect(screen.getByRole("link", { name: "Recharger" })).toHaveAttribute(
      "href",
      `/admin/messages/${ID}`,
    );
  });
});
