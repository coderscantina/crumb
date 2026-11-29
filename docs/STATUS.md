# Status

Updated 2026-11-29. Read by agents at the start of a thread; rewrite it before handing back.

This copy describes the branch `t3/polish-navigation-integrations`. The current state of `integration` is in `integration:docs/STATUS.md`.

## Branches

- `main` holds milestones 01 to 08, the repo side of 09 and the local part of 10, pushed to coderscantina/crumb.
- `integration` is `main` plus 219 commits (release wave, UX overhaul with the combined scope selector and project sections as routes, managed scripts, council round 2 fixes). Not merged into `main`.
- `t3/polish-navigation-integrations` (worktree `~/.t3/worktrees/crumb/t3-1c10737f-a7dabe0bc01e8f09`) branches from `main`, not from `integration`. It holds, committed and green on `bin/gate`, `bin/smoke-shared-host`, the fixtures, runtime and scanner checks and `bun tests/e2e/{publish,consent,locales,scan,hosted,release}.ts`:
  - the team / client / project switcher in steps, the phone version, full width content, service logos and the logo tile picker;
  - 55 more catalogue services (71) with 39 logos, and logos on scan findings;
  - project templates: start from another project, copy settings by section, a team template;
  - passkey sign-in (`laravel/passkeys` 0.3, `@simplewebauthn/browser` 14);
  - the white-label admin (Branding page, mails, install brand from env, a lighter accent step in dark mode);
  - the floating settings button, a parent cookie domain, the link handoff (decision 0016), a consent lifetime, Microsoft UET consent;
  - banner experiments with per-variant opt-in rates (decision 0017).
- A trial merge with `integration` conflicts in 100 files. `integration` already has the floating button (`settingsButton`), the cookie domain (`cookieDomain`), the consent lifetime (`reaskAfterAcceptDays`), Google Tag Manager and 19 of the 55 new catalogue services, and its own scope selector. Porting this branch onto `integration` waits for Mike's call.
- `t3/shopify-consent-install-guide` (another thread's worktree) is untouched by this run.

## Uncommitted work

None. `.env` and `.demo/` in this worktree are gitignored.

## Running

None.

## Waiting on Mike

- How to bring this branch onto `integration` (see the thread's final report). Recommended: port feature by feature onto a branch from `integration`, keep `integration`'s floating button, cookie domain, consent lifetime and catalogue entries, and drop this branch's duplicates.
- Decisions 0016 (link handoff) and 0017 (variant on consent records), and the open decisions this branch added to the milestone index: brand logos, captcha category, floating button default.
- New EN and DE source texts: 55 service descriptions and `cookieSettings`; the other 22 locales carry AI drafts.

## Next

1. Mike's call on the port, then the port and the e2e set of `integration` on the result.
2. Follow-ups in the milestone index's known gaps.
