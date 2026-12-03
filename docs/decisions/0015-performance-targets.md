# 0015: Performance targets beyond the loader budget

Status: Adopted by Mike on 2026-11-28

## Problem

Mike agreed the 6 KB loader budget, TCF lazy loading and WCAG 2.2 AA. The other targets in the [technical briefing](../technical-briefing.md#targets) are proposals.

## Constraints

- Targets need a measurement that CI or a milestone report can repeat.

## Choice

Tightened by Mike on adoption: loader under 4 KB gzipped (was 6 KB), banner UI chunk under 5 KB, TCF module under 5 KB, returning visitors one request of about 2 KB, CLS 0 from the banner, no runtime task over 50 ms on 4x CPU throttling, consent endpoint p95 under 100 ms on the shared-host reference.

## Rejected alternatives

- No numbers beyond the loader: leaves "sets the bar" unmeasurable.

## Consequences

- The runtime budget check fails the build on every target it measures, not only the loader. Milestone 05's load test covers the endpoint.

## Affected contracts

None directly.

Amended by Mike on 2026-12-01: the banner UI chunk budget is 5.5 KB gzipped (5,632 B), up from 5 KB, for the rated 2027 banner design (the "Choose what to allow" row, the services row with plural counts, "Always on" and the placeholder's "Always allow"), which brought the chunk to 5,359 B.

Amended by Mike on 2026-12-01, later the same day: the banner UI chunk budget is 6 KB gzipped (6,144 B), "for now", for the crumb mark on the settings button (+195 B) and the optional language switcher (+420 B). The chunk is 5,974 B.

Amended by Mike on 2026-12-02: the banner UI chunk budget is 8 KB gzipped (8,192 B), "for now", up from 6 KB, for a switch per service and the Global Privacy Control notice ([0028](0028-choices-per-service.md)). The chunk is 6,386 B, up from 6,141 B.

Amended by Mike on 2026-12-02: the loader budget is 5 KB gzipped (5,120 B), "for now", up from 4 KB, for the adversarial review fixes (the project key and GPC flag in the stored choice, beacons with retries, tabs that follow a choice, iframes stopped on revoke), choices per service with the page watcher ([0028](0028-choices-per-service.md)), and markup that names an unknown service. The loader is 4,437 B.

Tightened on 2026-12-03, after Mike asked to squeeze the runtime: the loader budget is 4 KB (4,096 B) again, and 4.5 KB (4,608 B) for projects with an opt-out region. The UI chunk budget is 6.5 KB (6,656 B). The build writes a loader per kind of project and minifies with Terser and esbuild. The loader is 4,070 B, 4,313 B with an opt-out region and 4,087 B with TCF; the UI chunk is 5,705 B. The settings button is a chunk of its own, 1,623 B, held to 2 KB. The main thread target is checked on the median of three runs.

Agreed with Mike on 2026-12-03: the pointer file is served with `stale-while-revalidate=86400`. A returning visitor's page no longer waits for it, and meets a new publish one page view later, for up to a day.
