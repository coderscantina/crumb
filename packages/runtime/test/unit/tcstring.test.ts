/** TC strings against the reference: iabtcf-es decodes what crumb encodes, crumb decodes what iabtcf-es encodes. */
import { describe, expect, test } from "bun:test";
import { GVL, TCModel, TCString } from "@iabtechlabtcf/core";
import { readFixture } from "../../../fixtures/src/index.ts";
import { day, decode, encode, type TcModel } from "../../src/tcf/tcstring.ts";

const fixtures = new URL("../../../fixtures/", import.meta.url);
const gvl = new GVL(await Bun.file(new URL("tcf/vendor-list.json", fixtures)).json());
const vectors: { decodable: string[]; invalid: string[] } = await Bun.file(new URL("tcf/vectors.json", fixtures)).json();

const ids = (vector: { forEach(each: (value: boolean, id: number) => void): void }): number[] => {
  const set: number[] = [];
  vector.forEach((value, id) => value && set.push(id));
  return set;
};

/** The reference decoder's reading, in crumb's model shape. */
function reference(tcString: string): TcModel {
  const model = TCString.decode(tcString);
  return {
    updated: Math.round(model.lastUpdated.getTime() / 100),
    cmpId: Number(model.cmpId),
    cmpVersion: Number(model.cmpVersion),
    consentScreen: Number(model.consentScreen),
    consentLanguage: model.consentLanguage.toLowerCase(),
    vendorListVersion: Number(model.vendorListVersion),
    policyVersion: Number(model.policyVersion),
    specialFeatureOptins: ids(model.specialFeatureOptins),
    purposeConsents: ids(model.purposeConsents),
    purposeLegitimateInterests: ids(model.purposeLegitimateInterests),
    publisherCC: model.publisherCountryCode,
    vendorConsents: ids(model.vendorConsents),
    vendorLegitimateInterests: ids(model.vendorLegitimateInterests),
    disclosedVendors: ids(model.vendorsDisclosed),
  };
}

/** The fixture choices: Accept all on the TCF fixture, for vendors 8, 21 and 755 of the fixture GVL. */
const acceptAll: TcModel = {
  updated: day(new Date("2026-11-28T09:30:00Z")),
  cmpId: 4095,
  cmpVersion: 1,
  consentScreen: 1,
  consentLanguage: "de",
  vendorListVersion: 172,
  policyVersion: 5,
  specialFeatureOptins: [1],
  purposeConsents: [1, 3, 4],
  purposeLegitimateInterests: [2, 7, 8, 9, 10],
  publisherCC: "AT",
  vendorConsents: [8, 21, 755],
  vendorLegitimateInterests: [8, 21, 755],
  disclosedVendors: [8, 21, 755],
};

/** A small deterministic generator, so a failing case can be rerun. */
function random(seed: number) {
  let state = seed;
  const next = () => ((state = (state * 1103515245 + 12345) % 2 ** 31) / 2 ** 31);
  const subset = (pool: number[]) => pool.filter(() => next() < 0.5);
  return { next, subset };
}

describe("encode", () => {
  test("day() is the spec's day timestamp in deciseconds", () => {
    expect(day(new Date("2026-11-28T23:59:59Z"))).toBe(Math.round(Date.UTC(2026, 10, 28) / 100));
  });

  test("the fixture choices decode to the same choices with the reference decoder", () => {
    const tcString = encode(acceptAll);
    expect(reference(tcString)).toEqual(acceptAll);
    expect(TCString.decode(tcString).isServiceSpecific).toBe(true);
    expect(TCString.decode(tcString).useNonStandardTexts).toBe(false);
    expect(TCString.decode(tcString).purposeOneTreatment).toBe(false);
    expect(TCString.decode(tcString).publisherRestrictions.numRestrictions).toBe(0);
  });

  test("the TCF fixture beacon carries the fixture choices", async () => {
    const beacon = await readFixture("Beacon", "beacons/tcf-accept.json");
    expect(beacon.tcString).toBe(encode(acceptAll));
    expect(reference(beacon.tcString ?? "")).toEqual(acceptAll);
  });

  test("a reject, empty vendor sections and IDs past 1000 round-trip", () => {
    const reject = { ...acceptAll, specialFeatureOptins: [], purposeConsents: [], purposeLegitimateInterests: [], vendorConsents: [], vendorLegitimateInterests: [] };
    expect(reference(encode(reject))).toEqual(reject);
    const wide = { ...acceptAll, vendorConsents: [1, 2, 3, 4, 1200], vendorLegitimateInterests: [40], disclosedVendors: [1, 2, 3, 4, 40, 1200] };
    expect(reference(encode(wide))).toEqual(wide);
  });

  test("200 random choices: the reference reads crumb's strings and crumb reads the reference's", () => {
    const { next, subset } = random(7);
    const vendors = Object.keys(gvl.vendors).map(Number);
    for (let run = 0; run < 200; run++) {
      const disclosed = subset(vendors);
      const ours: TcModel = {
        ...acceptAll,
        consentScreen: Math.floor(next() * 3),
        specialFeatureOptins: subset([1, 2]),
        purposeConsents: subset([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]),
        purposeLegitimateInterests: subset([2, 7, 8, 9, 10, 11]),
        vendorConsents: subset(disclosed),
        vendorLegitimateInterests: subset(disclosed),
        disclosedVendors: disclosed,
      };
      const tcString = encode(ours);
      expect(reference(tcString)).toEqual(ours);

      const model = new TCModel(gvl);
      Object.assign(model, { cmpId: ours.cmpId, cmpVersion: ours.cmpVersion, consentScreen: ours.consentScreen, publisherCountryCode: "AT", isServiceSpecific: true });
      model.created = model.lastUpdated = new Date(ours.updated * 100);
      model.specialFeatureOptins.set(ours.specialFeatureOptins);
      model.purposeConsents.set(ours.purposeConsents);
      model.purposeLegitimateInterests.set(ours.purposeLegitimateInterests);
      // The reference drops signals for vendors that declare no purpose on that legal basis; crumb's UI never offers them.
      model.vendorConsents.set(ours.vendorConsents.filter((id) => gvl.vendors[id]?.purposes.length));
      model.vendorLegitimateInterests.set(ours.vendorLegitimateInterests.filter((id) => gvl.vendors[id]?.legIntPurposes.length));
      model.vendorsDisclosed.set(ours.disclosedVendors);
      const theirs = TCString.encode(model);
      // The reference encoder always writes English as the consent language and adds a publisher TC segment.
      expect(decode(theirs)).toEqual(reference(theirs));
      // Both pick bit field or ranges per vendor section; the spec asks for the shorter, so crumb's is never longer.
      const again = encode({ ...reference(theirs), consentLanguage: "en" });
      expect(reference(again)).toEqual(reference(theirs));
      const segments = theirs.split(".");
      again.split(".").forEach((segment, index) => expect(segment.length).toBeLessThanOrEqual(segments[index]?.length ?? 0));
    }
  });
});

describe("decode", () => {
  test("the iabtcf-es test vectors read the same as with the reference decoder", () => {
    for (const vector of vectors.decodable) expect(decode(vector)).toEqual(reference(vector));
  });

  test("refuses version 1 strings and strings shorter than their fields", () => {
    for (const vector of vectors.invalid) expect(() => decode(vector)).toThrow();
    expect(() => decode("CQ")).toThrow();
    expect(() => decode("CQ!x")).toThrow();
  });
});
