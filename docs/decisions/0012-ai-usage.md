# 0012: AI for translation drafts, cookie classification and finding explanations

Status: Adopted by Mike on 2026-11-28

## Problem

Kit ships an AI layer on OpenRouter. Three crumb tasks are expensive by hand: 22 translations, unknown cookies, explaining scan results to clients.

## Constraints

- AI output never reaches a visitor or a legal text without a person confirming it.

## Choice

Use kit's AI actions for three jobs: draft translations from the reviewed DE and EN source, suggest category, vendor and description for unmatched cookies, and explain scan findings in plain language for clients.

## Rejected alternatives

- No AI: more manual work per locale and per scan.

## Consequences

- OpenRouter becomes a sub-processor for scan data. Visitor consent records never go to it.
- AI is optional for self-hosters: without a key, the features hide.

## Affected contracts

[Scanner protocol: matching](../contracts/scanner-protocol.md#matching)
