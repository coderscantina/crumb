# 0015: Performance targets beyond the loader budget

Status: Proposed

## Problem

Mike agreed the 6 KB loader budget, TCF lazy loading and WCAG 2.2 AA. The other targets in the [technical briefing](../technical-briefing.md#targets) are proposals.

## Constraints

- Targets need a measurement that CI or a milestone report can repeat.

## Choice

Recommended: banner UI chunk under 10 KB gzipped, returning visitors one request of about 2 KB, CLS 0 from the banner, no runtime task over 50 ms on 4x CPU throttling, consent endpoint p95 under 100 ms on the shared-host reference.

## Rejected alternatives

- No numbers beyond the loader: leaves "sets the bar" unmeasurable.

## Consequences

- Milestone 03 adds the size and long-task checks to the gate; milestone 05 adds the endpoint load test.

## Affected contracts

None directly.
