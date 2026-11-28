# Milestone 04: Control plane and publishing

## Outcome

An agency creates clients and projects, defines services, categories, texts, theme and policy, previews the banner, and publishes. Clients see what their rights allow.

## Dependencies and ownership

Requires 02 and 03. Control plane owns project models, queries, mutations, pages and publishing actions.

## Work

1. Clients and projects with domains; client rights read-only, approve, edit ([0003](../decisions/0003-tenancy.md)).
2. Services and categories editor, seeded with common services.
3. Texts per locale with overrides on top of the shipped sources.
4. Theme editor with live preview using the real runtime, and the guardrails from [design](../design.md).
5. Policy editor: default mode, region overrides, re-ask wait.
6. Publish: compile versioned file and locale files, write to `public/` or S3, bump version and scope version, optional client approval.
7. Embed snippet and install check.

## Acceptance criteria

- A project published in the admin works on a fixture site, and the file validates against the schema.
- A text-only change does not re-ask visitors; adding a service does.
- Client rights hold in tests for each of the three settings.
- Admin screenshots at 360, 768 and 1280 px in both modes.

## Evidence and handoff

Report in `evidence/m04-control-plane.md`. Consumed by 05, 06, 08, 09.
