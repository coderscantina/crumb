/** Additional Consent strings against the four examples of Google's specification (support.google.com/admanager/answer/9681920). */
import { describe, expect, test } from "bun:test";
import { readFixture } from "../../../fixtures/src/index.ts";
import { consentedAc, encodeAc } from "../../src/tcf/ac.ts";

const disclosed = [1, 2, 3, 4, 10];

describe("encodeAc", () => {
  test("disclosed, no decision yet: 2~~dv.1.2.3.4.10", () => {
    expect(encodeAc(disclosed, [])).toBe("2~~dv.1.2.3.4.10");
  });

  test("consent to all: 2~1.2.3.4.10~dv.", () => {
    expect(encodeAc(disclosed, disclosed)).toBe("2~1.2.3.4.10~dv.");
  });

  test("consent rejected for all: every provider disclosed, none consented", () => {
    expect(encodeAc(disclosed, [])).toBe("2~~dv.1.2.3.4.10");
  });

  test("consent to 1 and 10 only: 2~1.10~dv.2.3.4", () => {
    expect(encodeAc(disclosed, [10, 1])).toBe("2~1.10~dv.2.3.4");
  });

  test("names no ID twice and consents to no provider that was not disclosed", () => {
    expect(encodeAc([1, 2, 2, 3], [2, 2, 99])).toBe("2~2~dv.1.3");
  });

  test("the tcf-google fixture beacon carries Accept all for the config's providers", async () => {
    const beacon = await readFixture("Beacon", "beacons/tcf-google-accept.json");
    const config = await readFixture("Config", "configs/tcf-google.json");
    expect(beacon.acString).toBe(encodeAc(config.tcf?.atps ?? [], config.tcf?.atps ?? []));
  });
});

describe("consentedAc", () => {
  test("reads the consented providers back", () => {
    expect(consentedAc("2~1.10~dv.2.3.4")).toEqual([1, 10]);
    expect(consentedAc("2~~dv.1.2.3.4.10")).toEqual([]);
    expect(consentedAc("2~1.2.3.4.10~dv")).toEqual([1, 2, 3, 4, 10]);
  });

  test("a version 1 string and anything else consents to nothing", () => {
    expect(consentedAc("1~1.2.3")).toEqual([]);
    expect(consentedAc("")).toEqual([]);
  });
});
