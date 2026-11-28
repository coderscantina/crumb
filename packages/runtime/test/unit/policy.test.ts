import { describe, expect, test } from "bun:test";
import type { Policy } from "../../src/contract.ts";
import { modeFor, pickLocale, readRegion } from "../../src/policy.ts";

const policy: Policy = { default: "opt-in", regions: { "US-CA": "opt-out", US: "opt-in", EEA: "opt-in", UK: "opt-out", CH: "opt-out" }, reaskAfterRejectDays: 182 };

describe("modeFor", () => {
  test("uses opt-in without a region signal, whatever the default", () => {
    expect(modeFor({ ...policy, default: "opt-out" }, null)).toBe("opt-in");
  });

  test("prefers the region's own override, then its country, then its group, then the default", () => {
    expect(modeFor(policy, "US-CA")).toBe("opt-out");
    expect(modeFor(policy, "US-TX")).toBe("opt-in");
    expect(modeFor(policy, "GB")).toBe("opt-out");
    expect(modeFor(policy, "CH")).toBe("opt-out");
    expect(modeFor({ ...policy, default: "opt-out" }, "AT")).toBe("opt-in");
    expect(modeFor({ ...policy, default: "opt-out" }, "NO")).toBe("opt-in");
    expect(modeFor({ ...policy, default: "opt-out" }, "BR")).toBe("opt-out");
  });
});

describe("readRegion", () => {
  test("accepts region keys in any case and rejects everything else", () => {
    expect(readRegion("us-ca")).toBe("US-CA");
    expect(readRegion("AT")).toBe("AT");
    expect(readRegion("EEA")).toBe("EEA");
    expect(readRegion("Austria")).toBeNull();
    expect(readRegion("")).toBeNull();
    expect(readRegion(undefined)).toBeNull();
    expect(readRegion({ toUpperCase: () => "AT" })).toBeNull();
  });
});

describe("pickLocale", () => {
  test("takes the first tag the project offers, then the default", () => {
    expect(pickLocale(["de", "en"], ["fr-FR", "en-GB", "de"], "de")).toBe("en");
    expect(pickLocale(["de", "en"], ["fr"], "de")).toBe("de");
  });

  test("gives Norwegian Bokmål and Nynorsk the project's Norwegian", () => {
    expect(pickLocale(["en", "no"], ["nb-NO"], "en")).toBe("no");
    expect(pickLocale(["en", "no"], ["nn"], "en")).toBe("no");
  });
});
