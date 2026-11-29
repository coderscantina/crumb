# 0006: Opt-in and opt-out with per-region overrides

Status: Adopted by Mike on 2026-11-28

## Problem

Mike asked for different consent modes, including preselected. Pre-ticked consent is invalid in the EU (CJEU Planet49, 2019), so preselection only works where the law allows opt-out.

## Constraints

- EU, UK and CH need opt-in with reject on the first layer.
- US state laws allow opt-out and expect GPC to be honoured.

## Choice

Each project has a default mode and region overrides. Geo comes from a CDN header when present, otherwise from a lookup endpoint using DB-IP Lite, otherwise opt-in. GPC rejects non-necessary categories in opt-out regions.

## Rejected alternatives

- Opt-in only in v1: simpler, drops the preselected mode Mike asked for.
- A mode per project without geo: lets clients misconfigure EU sites.

## Consequences

- The runtime needs a geo signal path that doesn't break static delivery.
- The lookup endpoint is called only for projects with region overrides.

## Affected contracts

[Consent model: modes, regions](../contracts/consent-model.md#modes)

## Amendment, 2026-11-28

Mike confirmed what milestone 03 built: in an opt-out region a GPC signal counts as reject all. The choice is stored and sent as a consent beacon and no banner shows, so every GPC visitor creates a consent record as proof the signal was honoured.
