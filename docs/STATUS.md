# Status

Updated 2026-11-29. Read by agents at the start of a thread; rewrite it before handing back.

## Branches

- `main` (pushed to [coderscantina/crumb](https://github.com/coderscantina/crumb)) holds milestones 01 to 08, the repo side of 09 and the local part of 10. CI's Tests workflow is green on it.
- `integration` is `main` plus everything since, not merged into `main` or pushed:
  - the release wave: decisions 0014 to 0018 and amendments, consent records outliving deletion with a per-network rate limit, fair-use limits removed, the runtime Reject/Accept guardrail and the 4/5/5 KB budgets, the single-host edge at `consent.coderscantina.com`, TCF labels in 24 locales, the hosted DPA draft, the shared-host zip with its web installer, the Scanners page, the banner look presets;
  - the UX overhaul: scope selector and project sections as routes ([shell](../evidence/ux/shell.md)), dashboard and statistics on a daily rollup ([dashboard](../evidence/ux/dashboard.md)), managed scripts with 33 templates and the cookie information embed ([managed scripts](managed-scripts.md)), the polished project workspace with a publish review ([project](../evidence/ux/project.md)), onboarding, lists, settings, sign-in and shell polish ([app](../evidence/ux/app.md)).

  Green on it: `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks, and `bun tests/e2e/{onboarding,screens,shell,project,publish,managed,consent,dashboard,scan,hosted,release,locales}.ts`. Waiting for Mike to merge it into `main` and push.

## Uncommitted work

None.

## Running

- Demo at https://consent.crumb.test and https://site.crumb.test (Mike's nginx, `/opt/homebrew/etc/nginx/sites-enabled/40-crumb.conf`; MySQL `crumb_demo`; brew `php@8.5`), served from this worktree. A `schedule:run` loop plays cron, PID in `.demo/pids`. Stop: `kill` that PID, remove `40-crumb.conf`, `sudo nginx -s reload`.

## Waiting on Mike

- Merging `integration` into `main` and pushing. Recommended: yes.
- Proposed records [0019](decisions/0019-consent-statistics-rollup.md) (statistics rollup) and [0020](decisions/0020-managed-scripts-and-cookie-information.md) (managed scripts and cookie information). Recommended: adopt both.
- The design rules the UX wave wrote into [design.md](design.md) as proposed, and the other open decisions in the [milestone index](milestones/README.md#open-decisions), among them notifications for pending approvals and the installer setup code.
- Filling the 19 `[MIKE: ...]` blanks in `resources/legal/dpa/2026-11-draft.md` before the first hosted invite.
- The AWS apply of milestone 09, step by step, Mike's yes before every IAM step and every change to a shared resource ([evidence/m09-hosted-deploy.md](../evidence/m09-hosted-deploy.md)).

## Next

1. Merge `cr1-polish` (pre-round-2 layout fixes) when it reports back.
2. TCF certification readiness ([0022](decisions/0022-google-cmp-certification.md), [0023](decisions/0023-tcf-certification-choices.md), [gap analysis](../evidence/compliance/google-cmp-gap.md)), in phases:
   - W0 contract (`tcf-w0-contract`, running): optional schema fields, fixtures, a fixture CMP ID that is no real CMP, the traceability table in docs/tcf.md.
   - After W0, in parallel: runtime TCF (signal integrity, module split into core and UI, disclosures, Additional Consent string, re-consent, opt-in everywhere, API cannot grant, shared-domain TC string, limited ads, advanced Consent Mode), control plane (GVL auto-republish, CMP list guard, forced opt-in, standard texts, ATP sync, restrictions, publish problems), Google tags (catalogue links, AdSense and Google Publisher Tag templates).
   - Then: admin (TCF editor, ATP picker, status panel, suspension switch), validation harness (every controls catalogue check, the IAB CMP Validator extension in Chromium), operator docs and runbooks.
3. Council round 2 (Sol and Opus) on UX, design, parity, user centricity and compliance, until every axis is 9.
4. After the merge into `main`: the first release.
