import { describe, expect, test } from "bun:test";
import type { Config } from "../../src/contract.ts";
import { asks, parse, serialize, type Stored, uuid } from "../../src/state.ts";
import { readFixture } from "../../../fixtures/src/index.ts";

const fixture: Config = await readFixture("Config", "configs/opt-in-eu.json");
const day = 86400;
const at = 1_800_000_000;
const id = "3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c";
const rejected: Stored = { id, scope: fixture.scopeVersion, version: fixture.version, at, accepted: [], gpc: false };
const accepted: Stored = { ...rejected, accepted: ["functional", "analytics", "marketing"] };

describe("stored state", () => {
  test("round-trips through the cookie format", () => {
    expect(parse(serialize(accepted, fixture.project), fixture.project)).toEqual(accepted);
    expect(parse(serialize(rejected, fixture.project), fixture.project)).toEqual(rejected);
    expect(parse(serialize({ ...rejected, gpc: true }, fixture.project), fixture.project)).toEqual({ ...rejected, gpc: true });
    expect(serialize(accepted, fixture.project)).toBe(`${id}.2.3.${at}.functional+analytics+marketing.${fixture.project}.0`);
  });

  test("ignores values it did not write", () => {
    expect(parse(undefined, fixture.project)).toBeNull();
    expect(parse("yes", fixture.project)).toBeNull();
    expect(parse(`${id}.2.3`, fixture.project)).toBeNull();
  });

  test("ignores another project's choice and a choice from before the project key was stored", () => {
    expect(parse(serialize(accepted, "otherproject"), fixture.project)).toBeNull();
    expect(parse(`${id}.2.3.${at}.functional+analytics+marketing`, fixture.project)).toBeNull();
  });
});

describe("asks", () => {
  test("asks without a stored choice and after a scope change", () => {
    expect(asks(null, fixture, at)).toBe(true);
    expect(asks({ ...accepted, scope: fixture.scopeVersion - 1 }, fixture, at)).toBe(true);
  });

  test("keeps an accept through a publish that leaves the scope alone", () => {
    expect(asks({ ...accepted, version: fixture.version - 1 }, fixture, at)).toBe(false);
  });

  test("asks again 365 days after an accept, or after the policy's own wait", () => {
    expect(asks(accepted, fixture, at + 365 * day - 1)).toBe(false);
    expect(asks(accepted, fixture, at + 365 * day)).toBe(true);
    const longer: Config = { ...fixture, policy: { ...fixture.policy, reaskAfterAcceptDays: 396 } };
    expect(asks(accepted, longer, at + 396 * day - 1)).toBe(false);
    expect(asks(accepted, longer, at + 396 * day)).toBe(true);
    const shorter: Config = { ...fixture, policy: { ...fixture.policy, reaskAfterAcceptDays: 183 } };
    expect(asks(accepted, shorter, at + 183 * day)).toBe(true);
    expect(asks(rejected, shorter, at + fixture.policy.reaskAfterRejectDays * day - 1)).toBe(false);
  });

  test("asks again once the re-ask wait after a reject has passed", () => {
    const wait = fixture.policy.reaskAfterRejectDays * day;
    expect(asks(rejected, fixture, at + wait - 1)).toBe(false);
    expect(asks(rejected, fixture, at + wait)).toBe(true);
    expect(asks({ ...rejected, accepted: ["analytics"] }, fixture, at + wait)).toBe(true);
  });
});

test("uuid is a random v4 UUID", () => {
  const ids = new Set(Array.from({ length: 100 }, uuid));
  expect(ids.size).toBe(100);
  for (const value of ids) expect(value).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});
