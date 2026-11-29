# 0024: Banner experiments

Status: Adopted by Mike on 2026-11-29

## Problem

Hosted CMPs sell "opt-in rate optimisation": A/B tests of the banner, often used to find the design that makes Reject harder. Agencies ask for it. crumb can offer an honest version: one variant against the current banner, both inside the design guardrails, with opt-in rates per variant.

## Constraints

- The banner runtime runs on every page view of every client site. No extra cookie, storage or request for the experiment.
- Every guardrail in [design](../design.md) applies to the variant: equal Reject all and Accept all on the first layer, contrast, focus, no layout shift.
- A visitor who already chose never sees a different banner because of an experiment, and starting, stopping or changing one never asks anyone again. It is not a consent scope change ([consent model](../contracts/consent-model.md#asking-again)).
- Storing the variant on consent records is new data about visitors. Retention and access follow the records.

## Choice

- A project runs at most one experiment. Variant b changes layout, position, theme tokens and the first-layer texts (title, description, Accept all, Reject all, Settings) as project text overrides. Its custom CSS is always the main banner's, so the variant has no CSS path of its own around the Reject guardrail. The same server check (`App\Support\Theme::violations`) and the same editor preview check run on it as on the main theme. Once started it no longer changes; stop it and start a new one.
- Starting, stopping and applying take effect with the next publish, like any other banner change, so a client that approves publishes approves the variant too.
- The published config carries an optional `experiment`: `id`, `split` (10 to 90 percent on variant b), `since` (the first config version that ran it) and variant b's `theme`. Variant b's texts are full locale files at `<locales.base><locale>.b.json`. A visitor on variant a loads nothing extra; the loader grows by 176 B gzipped.
- The runtime creates the consent ID when it starts instead of at the choice (still stored only with the choice) and picks the variant from FNV-1a over the experiment id and the consent ID. No cookie, no storage, no request. A visitor whose stored choice is older than `since` keeps the main banner.
- The beacon carries an optional `variant` (`a` or `b`) only on a visitor's first choice after the banner was shown to them. Later changes, returning visitors and GPC rejects without a banner carry none.
- A consent record stores `variant` (one character, nullable) and `publications` stores the `experiment_id` it ran. The stats count records with a variant of the experiment's publications, per variant: answers, accept all, reject all, own choice and the opt-in rate per category, with a two-proportion z-test at 95 % once each variant has 100 answers. There is no shown count: that needs a beacon per banner view, before any choice.
- `variant` is exported with the record (CSV and PDF) and purged with it. Retention follows the team's records retention.
- Optional properties, so schema 1 stays: a runtime without the feature ignores `experiment`, and the endpoint accepts beacons without `variant`.

## Rejected alternatives

- A separate experiment cookie or localStorage key: more client-side storage on every site for a statistic.
- A "banner shown" beacon for a real shown count: one more request on every first visit, and a record about visitors who never chose.
- Free custom CSS per variant: the server cannot check that CSS keeps Reject all visible ([milestone index](../milestones/README.md#known-gaps), item 10).
- Bucketing returning visitors by their stored ID even when they chose before the experiment: they would see a different banner when they open the settings again.

## Consequences

- Rates count answers, not views. A variant that makes people leave without choosing looks no worse. The admin says so.
- A visitor without a stored choice gets a fresh consent ID, and with it maybe the other variant, on every page view until they choose.
- Consent records gain one column; nothing personal is in it, it is derived from the random consent ID.
- Mike decides whether storing the variant is acceptable as proposed.

## Affected contracts

[Consent model: published config and consent beacon](../contracts/consent-model.md#published-config), `$defs/Experiment`, `$defs/Variant`, `Config.experiment`, `Beacon.variant` in [schema.v1.json](../contracts/schema.v1.json).
