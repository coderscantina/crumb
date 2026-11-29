/** TC strings against the reference: iabtcf-es decodes what crumb encodes, crumb decodes what iabtcf-es encodes. */
import { describe, expect, test } from "bun:test";
import { GVL, PurposeRestriction, TCModel, TCString } from "@iabtechlabtcf/core";
import { readFixture } from "../../../fixtures/src/index.ts";
import { day, decode, encode, type Restriction, type TcModel } from "../../src/tcf/tcstring.ts";

const fixtures = new URL("../../../fixtures/", import.meta.url);
const gvl = new GVL(await Bun.file(new URL("tcf/vendor-list.json", fixtures)).json());
const vectors: { decodable: string[]; invalid: string[] } = await Bun.file(new URL("tcf/vectors.json", fixtures)).json();

const ids = (vector: { forEach(each: (value: boolean, id: number) => void): void }): number[] => {
  const set: number[] = [];
  vector.forEach((value, id) => value && set.push(id));
  return set;
};

/**
 * Restrictions as one entry per purpose and type, in that order, each vendor once and sorted, so two readings compare
 * however they were written. A foreign string may repeat an entry or a vendor; the reference merges those.
 */
function sorted(restrictions: Restriction[]): Restriction[] {
  const merged = new Map<string, Restriction>();
  for (const { purpose, type, vendors } of restrictions) {
    const entry = merged.get(`${purpose} ${type}`) ?? { purpose, type, vendors: [] };
    entry.vendors = [...new Set([...entry.vendors, ...vendors])].sort((a, b) => a - b);
    merged.set(`${purpose} ${type}`, entry);
  }
  return [...merged.values()].sort((a, b) => a.purpose - b.purpose || a.type - b.type);
}

/** The reference decoder's reading, in crumb's model shape. */
function reference(tcString: string): TcModel {
  const model = TCString.decode(tcString);
  const restrictions = model.publisherRestrictions;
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
    restrictions: sorted(
      restrictions.getRestrictions().map((restriction) => ({
        purpose: restriction.purposeId,
        type: restriction.restrictionType,
        vendors: restrictions.getVendors(restriction),
      })),
    ),
    disclosedVendors: ids(model.vendorsDisclosed),
  };
}

/** crumb's reading with the restrictions in the same order as `reference`. */
const ours = (tcString: string): TcModel => {
  const model = decode(tcString);
  return { ...model, restrictions: sorted(model.restrictions) };
};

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
  restrictions: [],
  disclosedVendors: [8, 21, 755],
};

/**
 * Accept all on the tcf-google fixture: purposes 2 and 7 need consent from the vendors that declare them flexible
 * (2: 8, 21 and 755; 7: 21 and 755), so those purposes move to consent and only vendor 8 keeps a legitimate interest
 * in purpose 7.
 */
const restricted: TcModel = {
  ...acceptAll,
  consentLanguage: "en",
  purposeConsents: [1, 2, 3, 4, 7],
  purposeLegitimateInterests: [7, 8, 9, 10],
  restrictions: [
    { purpose: 2, type: 1, vendors: [8, 21, 755] },
    { purpose: 7, type: 1, vendors: [21, 755] },
  ],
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

  test("publisher restrictions decode to the same purposes, types and vendors with the reference decoder", () => {
    const decoded = TCString.decode(encode(restricted)).publisherRestrictions;
    expect(decoded.numRestrictions).toBe(2);
    expect(decoded.getVendors(new PurposeRestriction(2, 1))).toEqual([8, 21, 755]);
    expect(decoded.getVendors(new PurposeRestriction(7, 1))).toEqual([21, 755]);
    expect(decoded.getRestrictionType(8, 7)).toBeUndefined();
    expect(reference(encode(restricted))).toEqual(restricted);
    expect(ours(encode(restricted))).toEqual(restricted);
  });

  test("the tcf-google fixture beacon, encoded by the reference, carries the same restrictions for the config's vendors", async () => {
    const beacon = await readFixture("Beacon", "beacons/tcf-google-accept.json");
    const config = await readFixture("Config", "configs/tcf-google.json");
    const selected = config.tcf?.vendors ?? [];
    // The reference writes purpose 2's vendors as the range 8 to 21, which the fixture GVL has no vendor between.
    const limited = (model: TcModel) => model.restrictions.map((entry) => ({ ...entry, vendors: entry.vendors.filter((id) => selected.includes(id)) }));
    const read = ours(beacon.tcString ?? "");
    expect(limited(read)).toEqual(restricted.restrictions);
    expect(limited(read)).toEqual(limited(reference(beacon.tcString ?? "")));
    expect(read).toMatchObject({ purposeConsents: restricted.purposeConsents, purposeLegitimateInterests: restricted.purposeLegitimateInterests });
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
      const model: TcModel = {
        ...acceptAll,
        consentScreen: Math.floor(next() * 3),
        specialFeatureOptins: subset([1, 2]),
        purposeConsents: subset([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]),
        purposeLegitimateInterests: subset([2, 7, 8, 9, 10, 11]),
        vendorConsents: subset(disclosed),
        vendorLegitimateInterests: subset(disclosed),
        restrictions: [2, 7, 9, 10].flatMap((purpose) => {
          const restrictedVendors = subset(disclosed);
          return restrictedVendors.length && next() < 0.5 ? [{ purpose, type: Math.floor(next() * 3), vendors: restrictedVendors }] : [];
        }),
        disclosedVendors: disclosed,
      };
      const tcString = encode(model);
      expect(reference(tcString)).toEqual(model);
      expect(ours(tcString)).toEqual(model);

      const theirModel = new TCModel(gvl);
      Object.assign(theirModel, { cmpId: model.cmpId, cmpVersion: model.cmpVersion, consentScreen: model.consentScreen, publisherCountryCode: "AT", isServiceSpecific: true });
      theirModel.created = theirModel.lastUpdated = new Date(model.updated * 100);
      theirModel.specialFeatureOptins.set(model.specialFeatureOptins);
      theirModel.purposeConsents.set(model.purposeConsents);
      theirModel.purposeLegitimateInterests.set(model.purposeLegitimateInterests);
      // The reference drops signals for vendors that declare no purpose on that legal basis; crumb's UI never offers them.
      theirModel.vendorConsents.set(model.vendorConsents.filter((id) => gvl.vendors[id]?.purposes.length));
      theirModel.vendorLegitimateInterests.set(model.vendorLegitimateInterests.filter((id) => gvl.vendors[id]?.legIntPurposes.length));
      theirModel.vendorsDisclosed.set(model.disclosedVendors);
      // With a GVL the reference only keeps a restriction a vendor's declarations allow, so its strings carry fewer.
      for (const { purpose, type, vendors } of model.restrictions) {
        for (const id of vendors) theirModel.publisherRestrictions.add(id, new PurposeRestriction(purpose, type));
      }
      const theirs = TCString.encode(theirModel);
      // The reference encoder always writes English as the consent language and adds a publisher TC segment.
      expect(ours(theirs)).toEqual(reference(theirs));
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
    for (const vector of vectors.decodable) expect(ours(vector)).toEqual(reference(vector));
  });

  test("refuses version 1 strings and strings shorter than their fields", () => {
    for (const vector of vectors.invalid) expect(() => decode(vector)).toThrow();
    expect(() => decode("CQ")).toThrow();
    expect(() => decode("CQ!x")).toThrow();
  });
});
