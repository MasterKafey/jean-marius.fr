// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { requireSession } from "@/features/auth/requireSession";
import { countUnreadMessages } from "@/features/messages-admin/adminReads";
import ProtectedLayout from "./layout";

vi.mock("@/features/auth/requireSession", () => ({ requireSession: vi.fn() }));
vi.mock("@/features/auth/actions", () => ({ logout: vi.fn() }));
vi.mock("@/features/messages-admin/adminReads", () => ({
  countUnreadMessages: vi.fn(),
}));
vi.mock("./AdminNav", () => ({
  AdminNav: (props: { role: string; unread?: number | null }) => (
    <nav aria-label="Administration">{`${props.role} unread=${props.unread}`}</nav>
  ),
}));

function session(role: "owner" | "agent") {
  vi.mocked(requireSession).mockResolvedValue({
    token: "tok",
    role,
    email: "jean@example.test",
  } as never);
}

beforeEach(() => vi.mocked(countUnreadMessages).mockReset());
afterEach(cleanup);

describe("ProtectedLayout", () => {
  it("fetches the unread count for the owner", async () => {
    session("owner");
    vi.mocked(countUnreadMessages).mockResolvedValue(3);
    render(await ProtectedLayout({ children: <p>page</p> }));
    expect(countUnreadMessages).toHaveBeenCalledWith("tok");
    expect(screen.getByRole("navigation")).toHaveTextContent("owner unread=3");
  });

  it("never calls the count for the agent", async () => {
    session("agent");
    render(await ProtectedLayout({ children: <p>page</p> }));
    expect(countUnreadMessages).not.toHaveBeenCalled();
    expect(screen.getByRole("navigation")).toHaveTextContent(
      "agent unread=null",
    );
  });

  it("renders without a badge when the count cannot be read", async () => {
    session("owner");
    vi.mocked(countUnreadMessages).mockResolvedValue(null);
    render(await ProtectedLayout({ children: <p>page</p> }));
    expect(screen.getByRole("navigation")).toHaveTextContent(
      "owner unread=null",
    );
  });
});
