import { describe, expect, test } from "bun:test";
import type { Config } from "../../src/contract.ts";
import { asks, newest, parse, serialize, type Stored, uuid, within } from "../../src/state.ts";
import { readFixture } from "../../../fixtures/src/index.ts";

const fixture: Config = await readFixture("Config", "configs/opt-in-eu.json");
const day = 86400;
const at = 1_800_000_000;
const id = "3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c";
const rejected: Stored = { id, scope: fixture.scopeVersion, version: fixture.version, at, accepted: [] };
const accepted: Stored = { ...rejected, accepted: ["functional", "analytics", "marketing"] };

describe("stored state", () => {
  test("round-trips through the cookie format", () => {
    expect(parse(serialize(accepted))).toEqual(accepted);
    expect(parse(serialize(rejected))).toEqual(rejected);
    expect(serialize(accepted)).toBe(`${id}.2.3.${at}.functional+analytics+marketing`);
  });

  test("ignores values it did not write", () => {
    expect(parse(undefined)).toBeNull();
    expect(parse("yes")).toBeNull();
    expect(parse(`${id}.2.3`)).toBeNull();
  });
});

describe("asks", () => {
  test("asks without a stored choice and after a scope change", () => {
    expect(asks(null, fixture, at)).toBe(true);
    expect(asks({ ...accepted, scope: fixture.scopeVersion - 1 }, fixture, at)).toBe(true);
  });

  test("keeps an accept until the scope changes or the consent lifetime has passed", () => {
    expect(asks({ ...accepted, version: fixture.version - 1 }, fixture, at)).toBe(false);
    expect(asks(accepted, fixture, at + 365 * day - 1)).toBe(false);
    expect(asks(accepted, fixture, at + 365 * day)).toBe(true);
    const short: Config = { ...fixture, policy: { ...fixture.policy, consentLifetimeDays: 30 } };
    expect(asks(accepted, short, at + 30 * day - 1)).toBe(false);
    expect(asks(accepted, short, at + 30 * day)).toBe(true);
  });

  test("asks again once the re-ask wait after a reject has passed", () => {
    const wait = fixture.policy.reaskAfterRejectDays * day;
    expect(asks(rejected, fixture, at + wait - 1)).toBe(false);
    expect(asks(rejected, fixture, at + wait)).toBe(true);
    expect(asks({ ...rejected, accepted: ["analytics"] }, fixture, at + wait)).toBe(true);
  });
});

test("within matches a domain and its subdomains only", () => {
  expect(within("example.com", "example.com")).toBe(true);
  expect(within("shop.example.com", "example.com")).toBe(true);
  expect(within("badexample.com", "example.com")).toBe(false);
  expect(within("example.com.evil.test", "example.com")).toBe(false);
});

test("newest picks the later choice", () => {
  expect(newest(null, rejected, { ...accepted, at: at + 1 }, null)).toEqual({ ...accepted, at: at + 1 });
  expect(newest(null, null)).toBeNull();
});

test("uuid is a random v4 UUID", () => {
  const ids = new Set(Array.from({ length: 100 }, uuid));
  expect(ids.size).toBe(100);
  for (const value of ids) expect(value).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});
