# 0022: Ready for Google CMP certification and IAB TCF validation

Status: Adopted by Mike on 2026-11-29

## Problem

Decision 0007 built TCF 2.3 but kept Google-certified CMP status outside v1, and the council review (round 1) found that EEA publishers using Google AdSense, Ad Manager or AdMob cannot move to crumb without it. Mike wants crumb to be fully compatible with Google's CMP requirements, to pass IAB TCF validation and Google's certification with ease, and to set the bar on compliance.

## Constraints

- IAB registration (CMP ID, annual fee) and the application to Google are Mike's actions.
- The runtime budgets of 0015 hold; non-TCF projects pay nothing for TCF.

## Choice

crumb meets every technical, UI and process requirement of IAB TCF CMP validation and of Google's CMP certification before the application, with each requirement traced to its source and to the code and test that prove it. Klaro, an open source consent manager, is studied as a reference. A gap analysis (2026-11-29) lists the requirements and the work; its decisions come back to Mike.

## Rejected alternatives

- Keep certification for later (0007): blocks the publishers Google's requirement covers.

## Consequences

- Supersedes the "outside v1" part of 0007 and the docs note of its 2026-11-29 amendment, which stays true until certification is granted.
- Additional Consent for Google's ad technology providers and any re-consent or UI rules Google sets become part of the TCF module.

## Affected contracts

[Consent model](../contracts/consent-model.md)
