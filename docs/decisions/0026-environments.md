# 0026: Environments

Status: Adopted by Mike on 2026-11-30. Follow-ups decided the same day: the consent state name as an optional schema 1 field, no basic auth for scans, links copied on create

## Problem

An agency relaunching a client site needs to set up and test the banner for the new site while the live site keeps running its current banner, then move the tested setup to production. Today that takes a separate project and a manual copy of its settings.

## Constraints

- The banner tag is a static file. The server cannot tell which host loads it, so each environment needs its own key, and the site switches the tag like any other environment variable.
- A fix on the live site must not wait for the relaunch.
- Production visitors keep their consent unless what they were asked about changes ([consent model](../contracts/consent-model.md#asking-again)).
- Test traffic must not end up in a client's proof of consent.

## Choice

- Every project has a production environment and any number of test environments with free names, such as "relaunch". A test environment can be deleted.
- A test environment is a `projects` row with a `parent_id` and a name; production is the parent row. It has its own key, domains, settings, services, scripts, scans, publications and records, and all project code works on it unchanged. Lists, counts, the scope selector and the dashboard show production only.
- A new test environment starts either as a copy of production or empty, chosen on creation. A copy takes every [copy group](../../app/Enums/ProjectCopyGroup.php), the privacy policy and imprint links included, and not the domains.
- **Promote** copies theme, services, scripts, policy, texts, locales and TCF from a test environment into production and publishes production. Domains, links and scan settings stay production's. Experiments stay with their environment.
- Publishing a test environment never needs approval. Promoting follows the client's right like any publish, and the client sees the full change list.
- The promote review lists the changes production published since the test environment was created or last promoted, so they can be redone in the test environment first or overwritten on purpose.
- Production visitors keep their choice through a promote, as long as the consent scope stays the same. Scope is compared by content, not by row identity.
- A test environment never reads or writes production's consent state, even with a shared `cookieDomain`. Test environments publish no `cookieDomain`, and their config carries an optional schema 1 field `state`, `crumb-<project key>`, the name the runtime stores the choice under (`config.state ?? "crumb"`). The scanner counts `crumb-<key>` as crumb's own state, like `crumb`.
- Beacons from test environments are recorded, kept 30 days, labelled as test in the records list, and left out of exports, statistics and the dashboard.
- A test environment behind a login is not scanned. A scan of a page that asks for a login fails, and its error says so.
- The admin shows environments as a switch in the project header. Every project section shows the chosen environment. A coloured bar shows when it is not production.
- After a promote the test environment stays, with a one-click delete.
- Creating, editing, publishing to and deleting a test environment need the right to edit the project. Promoting needs the right to publish.

## Rejected alternatives

- One settings draft with a staging and a production channel: simpler, but a live-site fix would ship the unfinished relaunch.
- No new level, a separate relaunch project and a copy of its settings: works today, but nothing groups the two and the history is split.
- The environment as a fourth step in the scope selector: one more step on every navigation, for a level most projects never use.
- Sharing production's consent cookie with test environments: when their scopes differ, each site treats the other's choice as outdated and asks again, back and forth.
- A state name derived from the key, with a reserved key form for test environments: +53 B gzipped on the loader against +19 B for the field, a meaning for keys they never had, and nothing in the config that says the project is a test environment.
- Basic auth credentials per test environment, sent by the scanner only to its domains (built in milestone 11, then reversed by Mike on 2026-11-30): stored secrets and a credential path in both drivers for sites that are usually scanned again once they go live.

## Consequences

- Each test environment is a full project in the database: its own key, published files and records.
- The site's code carries a different tag per environment.
- The internal beta waits for this ([0025](0025-internal-beta.md)).
