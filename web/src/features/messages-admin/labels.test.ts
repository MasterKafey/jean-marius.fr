import { describe, expect, it } from "vitest";
import {
  formatReceivedAt,
  replyHref,
  statusLabel,
  unreadLabel,
} from "./labels";

describe("labels", () => {
  it("labels the statuses", () => {
    expect(statusLabel("non_lu")).toBe("Non lu");
    expect(statusLabel("lu")).toBe("Lu");
    expect(statusLabel("traite")).toBe("Traité");
    expect(statusLabel("indesirable")).toBe("Indésirable");
  });

  it("formats the reception date in Paris time", () => {
    expect(formatReceivedAt("2026-12-12T14:05:00+01:00")).toBe(
      "12/12/2026 à 14:05",
    );
    expect(formatReceivedAt("2026-07-01T12:00:00Z")).toBe("01/07/2026 à 14:00");
    expect(formatReceivedAt("n'importe quoi")).toBe("");
  });

  it("encodes the reply link", () => {
    expect(replyHref("claire@example.com", "Un projet & plus")).toBe(
      "mailto:claire@example.com?subject=Re%3A%20Un%20projet%20%26%20plus",
    );
    expect(replyHref("a+b@example.com", "x")).toBe(
      "mailto:a%2Bb@example.com?subject=Re%3A%20x",
    );
  });

  it("words the unread count for assistive technology", () => {
    expect(unreadLabel(1)).toBe("1 message non lu");
    expect(unreadLabel(3)).toBe("3 messages non lus");
  });
});
