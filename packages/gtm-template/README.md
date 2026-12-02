# crumb Consent Mode template for Google Tag Manager

`template.tpl` is a Tag Manager tag template that sets Google Consent Mode v2 inside the container from the visitor's choices in the crumb banner. The crumb runtime already pushes Consent Mode to `dataLayer` by itself ([runtime](../runtime/README.md#behaviour)). Use the template when an agency wants the container to own Consent Mode: tags gated by consent in Tag Manager then follow the template's signals, and a container that moves to another site keeps the same setup.

## What it does

On the Consent Initialization trigger, the tag:

1. Sets the default for all seven signals (`ad_storage`, `ad_user_data`, `ad_personalization`, `analytics_storage`, `functionality_storage`, `personalization_storage`, `security_storage`): granted when its field says "Necessary", denied otherwise.
   With "Advanced Consent Mode" ticked it also sets `ads_data_redaction` to true, so Google Ads and Floodlight redact ad click identifiers while `ad_storage` is denied. It never sets `url_passthrough` ([0023](../../docs/decisions/0023-tcf-certification-choices.md)).
2. Reads `crumb.state()`. When a category is allowed already (a returning visitor, or a region where the project preselects categories), it sends an update right away.
3. Subscribes with `crumb.onChange(listener)` and sends an update after every change in the banner, with the same state `crumb:change` carries.

Each signal follows one crumb category, picked in the tag's fields. The defaults match crumb's service catalogue:

| Signal | Category |
| --- | --- |
| `ad_storage`, `ad_user_data`, `ad_personalization` | Marketing |
| `analytics_storage` | Analytics |
| `functionality_storage`, `personalization_storage` | Functional |
| `security_storage` | Necessary (always granted) |

The template maps categories, the runtime maps services. On a project whose marketing category holds no Google Ads service, the runtime keeps `ad_storage` denied after an accept, while the template grants it. The other way round, a visitor can accept one service of a category ([0028](../../docs/decisions/0028-choices-per-service.md)): the category is not accepted as a whole, so the template keeps its signals denied. Move the field to "None" for a signal no service of the project uses.

On TCF projects (the page has `__tcfapi`), the template sets the ad signals' denied default and leaves their updates to crumb's TCF module, which grants them from the visitor's TCF choices for Google.

### Basic and advanced Consent Mode

The template follows the crumb project: when its Consent Mode is advanced (`crumb.state().consentMode`), the template sets `ads_data_redaction` itself. Tick "Advanced Consent Mode" to force it when the page has no crumb state yet. The checkbox only sets `ads_data_redaction`; whether a tag fires before a choice is the container's setting:

- Basic: give every Google tag "Require additional consent for tag to fire" with the signals it needs, so it waits for the update after a choice.
- Advanced: Google tags keep only their built-in consent checks, fire on page load with the signals denied and send cookieless pings until the visitor allows them. Every other tag still needs "Require additional consent".

The template does not read the project's setting from the page, so the checkbox and the project must match. On TCF projects the ad signals stay with crumb's TCF module in both modes; the template does not set `gtag_enable_tcf_support` or `enableAdvertiserConsentMode`, because crumb maps the TC string to Consent Mode itself.

## Install

1. Keep the crumb tag first in the page's `<head>`, above the Tag Manager snippet. Do not load crumb from a tag inside the container: it would start after the tags it holds back, and `window.crumb` would be missing when this tag runs.
2. In Tag Manager, open Templates, New tag template, then the menu at the top right, Import, and pick `template.tpl`. Save.
3. Add a tag of the type "crumb Consent Mode". Check the signal fields, set the trigger to "Consent Initialization - All Pages" and save.
4. Under Admin, Container settings, turn on "Enable consent overview". Give each Google tag's built-in consent checks, and other tags "Require additional consent", the signals they need.
5. Preview the container: the Consent tab shows the default on "Consent Initialization" and an update after a choice in the banner.

The template is not in the Community Template Gallery yet. The gallery takes one template per repository, with a `metadata.yaml` and an Apache 2.0 `LICENSE` at its root, so publishing it means a separate repository. crumb has no Google developer ID, so the template calls no `gtagSet('developer_id.…')`.

## Certification

Google certifies the CMP and its TCF integration; no page of Google's certification requirements asks for a Tag Manager template. crumb's runtime sets Consent Mode by itself, so the template is an option for containers that own Consent Mode. It is not in the Community Template Gallery (see Install), so a reviewer will not find it there. Publishing it to the gallery is the operator's step, like the certification application ([gap analysis](../../evidence/compliance/google-cmp-gap.md), F3). Google asks for a developer ID only when one implementation is used across sites by unrelated companies; an operator that has one adds `gtagSet('developer_id.<id>', true)` and the key to the `write_data_layer` permission.

## Checks

`bun run check` parses every section of `template.tpl`, checks that the code requires only web template APIs, that the permissions cover every global, consent type and data layer key it uses and never allow `url_passthrough`, and runs the scenarios of its `___TESTS___` section in a stand-in for Tag Manager's test runner. The stand-in does not enforce the sandbox, so after a change also run the tests in the template editor's Tests tab.

## Sources

- Template format and sections: <https://developers.google.com/tag-platform/tag-manager/templates>, and Google's own consent template, <https://github.com/googleanalytics/gtm-consent-mode-examples/tree/main/vendor-agnostic-google-template>
- Consent APIs (`setDefaultConsentState`, `updateConsentState`, Consent Initialization, subscribing to a CMP from the sandbox): <https://developers.google.com/tag-platform/tag-manager/templates/consent-apis>
- Sandboxed API reference (`callInWindow`, `copyFromWindow`, `getType`, `logToConsole`): <https://developers.google.com/tag-platform/tag-manager/templates/api>
- Sandboxed JavaScript (ES5.1 with arrow functions and `const`, no `new`): <https://developers.google.com/tag-platform/tag-manager/templates/sandboxed-javascript>
- Permissions (`access_consent`, `access_globals`, `logging`, `write_data_layer`): <https://developers.google.com/tag-platform/tag-manager/templates/permissions>
- `gtagSet` and `ads_data_redaction`: <https://developers.google.com/tag-platform/tag-manager/templates/api>, <https://developers.google.com/tag-platform/security/guides/consent>
- Basic and advanced Consent Mode: <https://developers.google.com/tag-platform/security/concepts/consent-mode>
- Tests: <https://developers.google.com/tag-platform/tag-manager/templates/tests>
- Gallery submission and categories: <https://developers.google.com/tag-platform/tag-manager/templates/gallery>
- Consent Mode v2 signals and update on later pages: <https://developers.google.com/tag-platform/security/guides/consent>
- A published CMP template that subscribes through its CMP's own function: <https://github.com/osano/gtm-template/blob/main/template.tpl>
