# Milestone 08: 24 locales and the translation pipeline

## Outcome

All 24 EU languages ship with texts, DE and EN reviewed, the others AI drafted and checked, each labelled with its review state and source revision.

## Dependencies and ownership

Requires 04. Compliance owns `locales/` and the translation actions.

## Work

1. DE and EN legal source texts (drafted, then sent for review; reviewed text replaces the draft).
2. AI translation action drafting the 22 locales from the source, with the source revision recorded.
3. Review state per locale and key, stale flags when the source changes.
4. Admin translation editor for a person to check drafts.
5. Admin UI translations for DE and EN.

## Acceptance criteria

- Every key exists in all 24 locales, checked in the gate.
- Changing a DE source key marks its translations stale.
- The banner renders in each locale on the fixture site without overflow at 360 px.

## Evidence and handoff

Report in `evidence/m08-locales-and-ai.md`. Consumed by 10.
