import { describe, expect, it } from "vitest";
import { availableActions } from "./lifecycle";
import { STATUS_FILTERS, statusLabel } from "./statusLabel";

describe("statusLabel", () => {
  it.each([
    ["draft", false, "Brouillon"],
    ["in_review", false, "En relecture"],
    ["published", false, "Publié"],
    ["published", true, "Programmé"],
    ["unpublished", false, "Dépublié"],
  ] as const)("labels %s (scheduled %s) as %s", (status, scheduled, label) => {
    expect(statusLabel(status, scheduled)).toBe(label);
  });

  it("offers the exact filter labels", () => {
    expect(STATUS_FILTERS.map((f) => [f.value, f.label])).toEqual([
      [null, "Tous"],
      ["draft", "Brouillon"],
      ["in_review", "En relecture"],
      ["published", "Publié"],
      ["unpublished", "Dépublié"],
    ]);
  });
});

describe("availableActions", () => {
  const owner = { role: "owner", agentCanPublish: false } as const;
  const agent = { role: "agent", agentCanPublish: false } as const;
  const trustedAgent = { role: "agent", agentCanPublish: true } as const;

  it.each([
    [owner, "draft", ["submit", "publish", "delete"]],
    [owner, "in_review", ["back_to_draft", "publish", "delete"]],
    [owner, "published", ["unpublish"]],
    [owner, "unpublished", ["publish", "delete"]],
    [agent, "draft", ["submit"]],
    [agent, "in_review", ["back_to_draft"]],
    [agent, "published", []],
    [agent, "unpublished", []],
    [trustedAgent, "draft", ["submit", "publish"]],
    [trustedAgent, "in_review", ["back_to_draft", "publish"]],
    [trustedAgent, "unpublished", []],
  ] as const)("%o on %s → %o", (who, status, expected) => {
    expect(availableActions({ ...who, status })).toEqual(expected);
  });
});
