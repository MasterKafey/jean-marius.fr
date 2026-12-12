import type { components } from "@/lib/api/schema";

export const MESSAGE_ID = "0c9a7b4f-6d2e-4f3b-8a58-2b3c4d5e6f70";

export function messageView(
  overrides: Partial<components["schemas"]["ContactMessageView"]> = {},
): components["schemas"]["ContactMessageView"] {
  return {
    id: MESSAGE_ID,
    name: "Claire Martin",
    email: "claire@example.com",
    subject: "Un projet",
    message: "Bonjour,\nJe cherche un architecte.",
    status: "non_lu",
    receivedAt: "2026-12-12T14:05:00+01:00",
    ...overrides,
  };
}
