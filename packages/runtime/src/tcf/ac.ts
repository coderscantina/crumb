/**
 * Google's Additional Consent string, version 2: `2~<consented IDs>~dv.<disclosed IDs>`, IDs joined by dots. It names
 * Google's ad tech providers that are not in the Global Vendor List, beside a TC string and never without one
 * (https://support.google.com/admanager/answer/9681920, read 2026-11-29). A consented provider is not listed again
 * as disclosed, and no ID appears twice.
 */
export function encodeAc(disclosed: number[], consented: number[]): string {
  const ids = [...new Set(disclosed)];
  const granted = ids.filter((id) => consented.includes(id));
  return `2~${granted.join(".")}~dv.${ids.filter((id) => !consented.includes(id)).join(".")}`;
}

/** The consented provider IDs of an AC string. Anything that is not a version 2 string consents to nothing. */
export function consentedAc(acString: string): number[] {
  const [version, consented = ""] = acString.split("~");
  return version === "2" && consented ? consented.split(".").map(Number) : [];
}
