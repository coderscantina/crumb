# 0009: 24 EU locales, DE and EN legally reviewed

Status: Adopted by Mike on 2026-11-28

## Problem

Mike wants all 24 EU languages with reviewed legal texts. Reviewing all 24 costs several thousand euros a year and slows every text change.

## Constraints

- Texts must be legally sound in the languages agencies sell in first.
- Clients can override texts per project.

## Choice

Ship all 24 locales. DE and EN are reviewed by a lawyer and change only with Mike's approval. The other 22 are AI drafts of the reviewed source, checked by a person and labelled unreviewed until a review is funded.

## Rejected alternatives

- All 24 reviewed: highest cost, slowest changes.
- DE and EN only: drops languages agencies need.

## Consequences

- The locale pipeline tracks the source revision each translation was made from, so a source change flags stale translations.
- Who reviews DE and EN, and the budget, are open.

## Affected contracts

None directly.

## Amendment, 2026-11-28

Mike decided that the first release ships the DE and EN texts, the TCF labels and the other 22 locales labelled unreviewed. No lawyer review is scheduled; it happens when a client pays for it or Mike orders it. The 22 locales stay AI drafts until a person checks them. The labels in the admin say so; the banner does not.

## Amendment, 2026-11-29

Mike added Norwegian (`no`), Turkish (`tr`) and Ukrainian (`uk`) beyond the 24 EU languages, after the council review found agencies need them. They are AI drafted from the DE and EN sources and labelled unreviewed like the 22 others.
