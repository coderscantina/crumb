# 0007: IAB TCF 2.3 in the first release

Status: Adopted by Mike on 2026-11-28

## Problem

Sites that sell programmatic ads through Google AdSense or Ad Manager need a TCF CMP. Mike wants that in v1.

## Constraints

- The loader budget must hold for sites that don't use TCF.
- IAB registers a CMP per operator; self-hosters can't use hosted crumb's CMP ID.
- Registration costs an annual fee.

## Choice

A per-project lazy module: TCF projects get the `__tcfapi` stub inline and a TCF module (GVL-aware UI, TC string encoder) on demand. Hosted crumb uses its own CMP ID; self-hosters set theirs or leave TCF off. Coder's Cantina registers with IAB only when a client needs TCF; until then the module is built and validated against IAB's test vectors and tooling.

## Rejected alternatives

- TCF later: Mike wants it in v1.
- Always bundled: every site pays the size.
- TCF only on hosted: self-hosters with their own registration would be locked out.
- Register now: the fee runs before anything ships.

## Consequences

- Milestone 07 is large. The GVL needs a scheduled sync.
- The purpose and vendor model in the consent model stays TCF-compatible.
- Google-certified CMP status follows registration, outside v1.

## Affected contracts

[Consent model](../contracts/consent-model.md), [Scanner protocol](../contracts/scanner-protocol.md) (TCF vendor IDs on services)

## Amendment, 2026-11-28

Mike confirmed the strict semantics milestone 07 built: reject all also objects to every legitimate interest; GDPR applies to all traffic of a TCF project, opt-out regions included; choices made without the TCF switches (the public API, a GPC reject) give every TCF choice only when every category was accepted; categories still decide what runs, so no limited ads load before a choice.

## Amendment, 2026-11-29

The README and the install guides say plainly that publishers in the EEA using Google AdSense, Ad Manager or AdMob need a Google-certified CMP, which crumb is not yet, so agencies know before they migrate such a site.
