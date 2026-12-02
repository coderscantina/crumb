import { describe, expect, test } from "bun:test";
import type { Experiment } from "../../src/contract.ts";
import { assign } from "../../src/variant.ts";
import { type Stored, uuid } from "../../src/state.ts";

const experiment: Experiment = {
  id: "01jdx7q3m4n5p6r7s8t9v0w1x2",
  since: 5,
  split: 50,
  theme: { layout: "bar", position: "bottom", tokens: {}, css: "" },
};
const ids = Array.from({ length: 10_000 }, uuid);
const share = (split: number, id = experiment.id) =>
  ids.filter((consentId) => assign({ ...experiment, id, split }, null, consentId) === "b").length / ids.length;

describe("experiment variants", () => {
  // Pinned: a change to the hash would move visitors of a running experiment to the other variant.
  test("the same consent ID always gets the same variant", () => {
    expect(assign(experiment, null, "5b8d1f3a-6c2e-4a9b-a7d4-3e5f7a9b1c2d")).toBe("a");
    expect(assign(experiment, null, "3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c")).toBe("b");
  });

  test("splits visitors by the configured share", () => {
    expect(share(50)).toBeCloseTo(0.5, 1);
    expect(share(10)).toBeCloseTo(0.1, 1);
    expect(share(90)).toBeCloseTo(0.9, 1);
  });

  test("each experiment splits visitors afresh", () => {
    const other = "01jdx7q3m4n5p6r7s8t9v0w1x3";
    const same = ids.filter((id) => assign(experiment, null, id) === assign({ ...experiment, id: other }, null, id)).length;
    expect(same / ids.length).toBeCloseTo(0.5, 1);
  });

  test("a visitor who chose before the experiment keeps the main banner", () => {
    const stored: Stored = { id: ids[0] ?? "", scope: 1, version: 4, at: 0, accepted: [], gpc: false };
    expect(assign(experiment, stored, stored.id)).toBeUndefined();
    expect(assign(experiment, { ...stored, version: 5 }, stored.id)).toBe(assign(experiment, null, stored.id));
  });
});
