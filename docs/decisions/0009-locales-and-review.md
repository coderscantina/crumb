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
