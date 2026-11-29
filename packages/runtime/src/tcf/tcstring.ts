/**
 * TC strings of TCF 2.3: the core segment with its publisher restrictions and the mandatory disclosed vendors segment,
 * as the "Consent string and vendor list formats v2" spec lays them out. crumb writes no publisher TC segment, and
 * always writes IsServiceSpecific 1, UseNonStandardTexts 0 and PurposeOneTreatment 0.
 */

/** What a TC string says. IDs are 1-based; lists hold the IDs whose bit is set. */
export interface TcModel {
  /** Created and LastUpdated, which TCF 2.3 sets to the same day: deciseconds since the epoch at 00:00 UTC. */
  updated: number;
  cmpId: number;
  cmpVersion: number;
  consentScreen: number;
  /** ISO 639-1, two letters. */
  consentLanguage: string;
  vendorListVersion: number;
  policyVersion: number;
  specialFeatureOptins: number[];
  purposeConsents: number[];
  purposeLegitimateInterests: number[];
  /** ISO 3166-1 alpha-2. */
  publisherCC: string;
  vendorConsents: number[];
  vendorLegitimateInterests: number[];
  /** Publisher restrictions. crumb writes type 1 only: these vendors need consent for the purpose. */
  restrictions: Restriction[];
  disclosedVendors: number[];
}

/** One publisher restriction: 0 forbids the purpose, 1 requires consent, 2 requires legitimate interest. */
export interface Restriction {
  purpose: number;
  type: number;
  vendors: number[];
}

const ALPHABET = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_";

/** The day of `date` as the spec writes it: `Math.round(Date.UTC(year, month, day) / 100)`. */
export function day(date: Date): number {
  return Math.round(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()) / 100);
}

export function encode(model: TcModel): string {
  const core =
    int(2, 6) +
    int(model.updated, 36) +
    int(model.updated, 36) +
    int(model.cmpId, 12) +
    int(model.cmpVersion, 12) +
    int(model.consentScreen, 6) +
    letters(model.consentLanguage) +
    int(model.vendorListVersion, 12) +
    int(model.policyVersion, 6) +
    "10" +
    field(model.specialFeatureOptins, 12) +
    field(model.purposeConsents, 24) +
    field(model.purposeLegitimateInterests, 24) +
    "0" +
    letters(model.publisherCC) +
    vendors(model.vendorConsents) +
    vendors(model.vendorLegitimateInterests) +
    int(model.restrictions.length, 12) +
    model.restrictions.map(({ purpose, type, vendors }) => int(purpose, 6) + int(type, 2) + ranges(vendors)).join("");
  return `${base64(core)}.${base64("001" + vendors(model.disclosedVendors))}`;
}

/** Reads a TC string's core and disclosed vendors segments. Throws on anything that is not a version 2 string. */
export function decode(tcString: string): TcModel {
  const [core = "", ...segments] = tcString.split(".");
  let bits = "";
  let at = 0;
  const read = (length: number): number => {
    if (at + length > bits.length) throw new Error("TC string too short");
    return parseInt(bits.slice(at, (at += length)), 2);
  };
  const readLetters = (): string => String.fromCharCode(97 + read(6), 97 + read(6));
  const readField = (length: number): number[] => {
    const ids: number[] = [];
    for (let id = 1; id <= length; id++) if (read(1)) ids.push(id);
    return ids;
  };
  const readRanges = (): number[] => {
    const ids: number[] = [];
    for (let entries = read(12); entries > 0; entries--) {
      const range = read(1);
      const first = read(16);
      for (let id = first, last = range ? read(16) : first; id <= last; id++) ids.push(id);
    }
    return ids;
  };
  const readVendors = (): number[] => {
    const max = read(16);
    return read(1) ? readRanges() : readField(max);
  };

  bits = unbase64(core);
  if (read(6) !== 2) throw new Error("not a version 2 TC string");
  const updated = read(36);
  read(36);
  const model: TcModel = {
    updated,
    cmpId: read(12),
    cmpVersion: read(12),
    consentScreen: read(6),
    consentLanguage: readLetters(),
    vendorListVersion: read(12),
    policyVersion: read(6),
    specialFeatureOptins: (read(2), readField(12)),
    purposeConsents: readField(24),
    purposeLegitimateInterests: readField(24),
    publisherCC: (read(1), readLetters().toUpperCase()),
    vendorConsents: readVendors(),
    vendorLegitimateInterests: readVendors(),
    restrictions: [],
    disclosedVendors: [],
  };
  for (let entries = read(12); entries > 0; entries--) model.restrictions.push({ purpose: read(6), type: read(2), vendors: readRanges() });
  for (const segment of segments) {
    bits = unbase64(segment);
    at = 0;
    if (read(3) === 1) model.disclosedVendors = readVendors();
  }
  return model;
}

function int(value: number, length: number): string {
  return value.toString(2).padStart(length, "0");
}

function letters(code: string): string {
  return int(code.toLowerCase().charCodeAt(0) - 97, 6) + int(code.toLowerCase().charCodeAt(1) - 97, 6);
}

function field(ids: number[], length: number): string {
  let bits = "";
  for (let id = 1; id <= length; id++) bits += ids.includes(id) ? "1" : "0";
  return bits;
}

function sort(ids: number[]): number[] {
  return [...new Set(ids)].sort((a, b) => a - b);
}

/** NumEntries, then one entry per run of consecutive IDs. */
function ranges(ids: number[]): string {
  const runs: [number, number][] = [];
  for (const id of sort(ids)) {
    const last = runs.at(-1);
    if (last && last[1] === id - 1) last[1] = id;
    else runs.push([id, id]);
  }
  return int(runs.length, 12) + runs.map(([first, last]) => (first === last ? "0" + int(first, 16) : "1" + int(first, 16) + int(last, 16))).join("");
}

/** MaxVendorId, then a bit field or range entries, whichever is shorter. */
function vendors(ids: number[]): string {
  const max = sort(ids).at(-1) ?? 0;
  const range = ranges(ids);
  return int(max, 16) + (range.length < max ? "1" + range : "0" + field(ids, max));
}

/** Base64url without padding characters, the bits padded with zeros to whole 24-bit groups as iabtcf-es does. */
function base64(bits: string): string {
  bits += "0".repeat((24 - (bits.length % 24)) % 24);
  let text = "";
  for (let at = 0; at < bits.length; at += 6) text += ALPHABET[parseInt(bits.slice(at, at + 6), 2)];
  return text;
}

function unbase64(text: string): string {
  let bits = "";
  for (const char of text) {
    const value = ALPHABET.indexOf(char);
    if (value < 0) throw new Error("not base64url");
    bits += int(value, 6);
  }
  return bits;
}
