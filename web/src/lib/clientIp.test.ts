import { describe, expect, it } from "vitest";
import { clientIpFrom } from "./clientIp";

describe("clientIpFrom", () => {
  it("keeps the rightmost entry, set by the trusted proxy", () => {
    expect(clientIpFrom("1.1.1.1, 2.2.2.2")).toBe("2.2.2.2");
    expect(clientIpFrom(" 2001:db8::1 ")).toBe("2001:db8::1");
  });

  it("returns null without a usable entry", () => {
    expect(clientIpFrom(null)).toBeNull();
    expect(clientIpFrom(" ")).toBeNull();
    expect(clientIpFrom("")).toBeNull();
    expect(clientIpFrom("1.1.1.1, ")).toBeNull();
  });
});
