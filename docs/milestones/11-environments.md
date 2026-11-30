# Milestone 11: Environments

## Outcome

A project can have test environments next to production. An agency sets up a relaunch's banner in a test environment, tests it on the staging site, and promotes it to production, as decided in [0026](../decisions/0026-environments.md).

## Dependencies and ownership

Requires 04, 05 and 06. Control plane owns it. Changes to the published config schema, the runtime's stored state, and `create_app_tables` are part of this milestone; the schema change waits for Mike's schema version decision before it lands.

## Work

1. Data model: `parent_id` and an environment name on `projects`, in `create_app_tables`. Lists, counts, the scope selector and the dashboard keep to production.
2. Create a test environment from a copy of production or empty, and delete it. Reuse `CopyProjectSettings` and its copy groups.
3. Promote: copy every group but links (and not domains, scan settings, experiments) into production, then publish through the normal path, approval included. The promote review lists production's publishes since the environment was created or last promoted.
4. Consent separation: test environments publish no `cookieDomain` and store their state under their own name. Propose the mechanism to Mike first.
5. Test records: kept 30 days, labelled as test, left out of exports, statistics and the dashboard.
6. Scanner: encrypted basic auth credentials per test environment, sent only to its own domains.
7. Admin: an environment switch in the project header, every project section on the chosen environment, a coloured bar off production. Write the bar into [design](../design.md).

## Acceptance criteria

- A test environment created from production publishes its own file under its own key, with no approval, and production's file does not change.
- A promote of a test environment with an added service publishes production through the client's approval, and production visitors are asked again. A promote with only text or theme changes keeps their choice.
- On a fixture site with `cookieDomain`, a choice on the test environment's host does not change production's stored choice, and the other way round.
- A beacon from a test environment is recorded, shows as test, and is missing from exports, statistics and the dashboard; the purge removes it after 30 days.
- A scan of a fixture page behind basic auth finds its cookies; the credentials are not sent to any other host.
- Every new query, mutation and endpoint has a cross-team and cross-client test.

## Evidence and handoff

Report in `evidence/m11-environments.md`, with screenshots of the switch, the bar and the promote review in `evidence/m11/`.
