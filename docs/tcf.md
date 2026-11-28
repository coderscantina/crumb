# TCF

IAB TCF 2.3 for projects that sell programmatic ads ([0007](decisions/0007-tcf-in-v1.md)). The semantics are in the [consent model](contracts/consent-model.md#tcf), the runtime side in [packages/runtime](../packages/runtime/README.md#tcf). This page is the operator's view.

## Turning it on

TCF stays off for every project until the installation has an IAB CMP ID. Every TC string names the CMP that made it, so a self-hoster uses their own registration or leaves TCF off; hosted crumb has no registration yet.

| Variable | Default | Is |
| --- | --- | --- |
| `CRUMB_TCF_CMP_ID` | unset | The IAB CMP ID. Unset: no project publishes TCF, `tcf:sync` never calls IAB |
| `CRUMB_TCF_CMP_VERSION` | `1` | The CMP version in every TC string. Raise it when the banner changes in a way vendors should tell apart |
| `CRUMB_TCF_GVL_URL` | `https://vendor-list.consensu.org/v3` | Where `tcf:sync` reads `vendor-list.json` and `purposes-<lang>.json` |

Then, per project, the TCF tab: switch TCF on, pick the vendors the publisher works with, enter the publisher's country, and link each service to its vendor. A publish writes the TCF config, the TCF texts in every locale file, the `__tcfapi` stub in the project file, and `crumb-tcf.<hash>.js` beside it ([publishing](publishing.md)).

## The Global Vendor List

`php artisan tcf:sync` runs hourly from the scheduler. IAB requires CMPs to fetch the GVL on the server and to honour its `Cache-Control`, so the command asks IAB only once the `max-age` of the last answer has passed (a week when IAB sends none), and does nothing without a CMP ID. It stores the newest `vendor-list.json` and the purpose translations for every shipped locale (`purposes-<lang>.json`, English for a locale IAB does not translate) in `tcf_vendor_lists`. A newer version replaces the stored one; what earlier publishes compiled stays in `publications`.

Browsers never load the GVL: a publish compiles the selected vendors' declarations and the purpose texts into the project's locale files. Projects pick up a new GVL version on their next publish. Adding a vendor or a new TCF policy version asks visitors again; a new GVL version alone does not, which the spec leaves to the CMP.

crumb's own labels around the GVL texts are in `locales/tcf/<locale>.json`; a locale without that file uses English.

## Not done yet

- No IAB registration, so no real CMP ID. Tests and fixtures use CMP ID 2 as a test ID; it must not be used in production.
- IAB's CMP Validator (a browser extension against a live site) was not run; see `evidence/m07-tcf.md` for what was checked instead.
- No publisher restrictions, no publisher TC segment, no stacks on the first layer, no `getVendorList` command.
