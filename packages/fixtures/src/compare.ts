import type { FoundCookie, PageScan, ScanResult } from "../../runtime/src/contract.ts";

/** Lifetimes count from when the page settled, so two runs differ by the time between them. */
const LIFETIME_TOLERANCE_SECONDS = 60;

/** The runtime's own consent state: the cookie and storage key `crumb`. It is runtime-owned and never a finding. */
export const OWN_STATE_NAME = "crumb";
/** The storage key of the TC string on TCF projects, also crumb's own state. */
export const OWN_TCF_STATE_NAME = "crumb-tcf";

/**
 * Compares two scan results the way milestone 06's acceptance reads "equal".
 * Ignores job, driver, timestamps, request initiators, ports in page URLs, order, and crumb's own state.
 * Returns one line per difference, empty when equal.
 */
export function compareScans(actual: ScanResult, expected: ScanResult): string[] {
  const differences: string[] = [];
  const actualPages = byPage(actual.pages);
  const expectedPages = byPage(expected.pages);

  for (const [key, page] of expectedPages) {
    const found = actualPages.get(key);
    if (!found) {
      differences.push(`${key}: missing`);
      continue;
    }
    differences.push(...comparePage(key, found, page));
  }
  for (const key of actualPages.keys()) {
    if (!expectedPages.has(key)) differences.push(`${key}: not expected`);
  }
  if (actual.errors.length > 0) differences.push(`errors: ${actual.errors.map((error) => error.message).join("; ")}`);
  return differences;
}

function comparePage(key: string, actual: PageScan, expected: PageScan): string[] {
  const differences: string[] = [];
  const actualCookies = new Map(withoutOwnState(actual.cookies).map((cookie) => [cookieKey(cookie), cookie]));
  const expectedCookies = new Map(expected.cookies.map((cookie) => [cookieKey(cookie), cookie]));

  for (const [name, cookie] of expectedCookies) {
    const found = actualCookies.get(name);
    if (!found) differences.push(`${key}: cookie ${name} missing`);
    else if (!sameCookie(found, cookie)) differences.push(`${key}: cookie ${name} is ${describe(found)}, expected ${describe(cookie)}`);
  }
  for (const name of actualCookies.keys()) {
    if (!expectedCookies.has(name)) differences.push(`${key}: cookie ${name} not expected`);
  }

  const storage = (page: PageScan) =>
    page.storage.filter((item) => item.key !== OWN_STATE_NAME && item.key !== OWN_TCF_STATE_NAME).map((item) => `${item.type}:${item.key}`);
  differences.push(...compareSets(`${key}: storage`, storage(actual), storage(expected)));
  differences.push(
    ...compareSets(
      `${key}: request host`,
      actual.requests.map((request) => request.host),
      expected.requests.map((request) => request.host),
    ),
  );
  return differences;
}

function byPage(pages: PageScan[]): Map<string, PageScan> {
  return new Map(pages.map((page) => [`${page.pass} ${withoutPort(page.url)}`, page]));
}

export function withoutPort(url: string): string {
  const parsed = new URL(url);
  parsed.port = "";
  return parsed.href;
}

function withoutOwnState(cookies: FoundCookie[]): FoundCookie[] {
  return cookies.filter((cookie) => cookie.name !== OWN_STATE_NAME && cookie.name !== OWN_TCF_STATE_NAME);
}

function cookieKey(cookie: FoundCookie): string {
  return `${cookie.name}@${cookie.domain}${cookie.path}`;
}

function sameCookie(actual: FoundCookie, expected: FoundCookie): boolean {
  const sameLifetime =
    actual.lifetime === null || expected.lifetime === null
      ? actual.lifetime === expected.lifetime
      : Math.abs(actual.lifetime - expected.lifetime) <= LIFETIME_TOLERANCE_SECONDS;
  return (
    sameLifetime &&
    actual.httpOnly === expected.httpOnly &&
    actual.secure === expected.secure &&
    actual.sameSite === expected.sameSite
  );
}

function describe(cookie: FoundCookie): string {
  const flags = [cookie.httpOnly && "HttpOnly", cookie.secure && "Secure", `SameSite=${cookie.sameSite}`].filter(Boolean);
  return `${cookie.lifetime === null ? "session" : `${cookie.lifetime}s`} ${flags.join(" ")}`;
}

function compareSets(label: string, actual: string[], expected: string[]): string[] {
  const have = new Set(actual);
  const want = new Set(expected);
  return [
    ...[...want].filter((item) => !have.has(item)).map((item) => `${label} ${item} missing`),
    ...[...have].filter((item) => !want.has(item)).map((item) => `${label} ${item} not expected`),
  ];
}
