# Platform integrations

What the install guide in the admin (a project's overview, `InstallGuide.vue`) tells people for platforms that need more than the tag. Checked against the vendors' docs and Shopware's `trunk` source on 2026-11-30, not against a live shop or app. None of it adds bytes or requests to the runtime.

## Shopify consent bridge

Shopify's analytics and pixels read their consent from the [Customer Privacy API](https://shopify.dev/docs/api/customer-privacy), not from crumb. The Shopify tab shows [shopify-consent.js](../resources/js/snippets/shopify-consent.js), which goes into `layout/theme.liquid` right after the crumb tag. It loads Shopify's `consent-tracking-api` feature with `loadFeatures` and calls `setTrackingConsent` with the categories in `crumb.state()`, once on load and on every `crumb.onChange`. The theme runs on Shopify's storefront domain, so the call needs none of the parameters Shopify asks of custom storefronts. A headless storefront needs them, and this snippet does not cover it.

| Shopify purpose | crumb category key |
| --- | --- |
| `analytics` | `analytics` |
| `marketing` | `marketing` |
| `preferences` | `functional` |
| `sale_of_data` | `marketing` |

- `necessary` has no Shopify purpose. Custom categories are not mapped; to map one, edit the `consent` object in the pasted snippet.
- A category the project does not have is left out of the call, so Shopify's own rule for that purpose applies.
- `sale_of_data` is `true` when the visitor allows it. Shopify enforces it apart from consent and advises caution when combining the two. In US opt-out regions crumb has no separate "do not sell" switch: the visitor opts out by rejecting all or switching marketing off, and a Global Privacy Control signal rejects for them (Shopify also reads that signal itself in its sale opt-out regions, and `setTrackingConsent` cannot change what it does with it). So the opt-out choice and the marketing choice are the same value, in opt-out and opt-in regions alike, and the snippet needs no branch for the mode. A project that sells or shares data under a service outside `marketing` has to change this line.
- Nothing is sent before a choice (`consentId` is null). Shopify says consent should only be recorded on a visitor's action, never automatically, and that a sale opt-out should start with the customer, not with a page load. That also means an opt-out region's preselected categories are not sent as consent, and nobody is opted out of sale by only opening a page.
- On load, a stored choice is sent again. It repeats what the visitor chose; Shopify's guidance does not cover this case. This is how most withdrawals arrive: when a script that ran is revoked, the runtime reloads the page and fires no change event. When crumb asks again (new consent scope, or the wait passed), its state has the old consent ID and no accepted category until the visitor answers, so Shopify gets a no too. In an opt-out region it gets the preselected categories.
- The snippet sits high in `<head>`, so it tries to load the API at once, then at `DOMContentLoaded` and `load`. Shopify does not document when `window.Shopify.loadFeatures` appears.

In the Shopify admin, under Settings, Customer privacy, Cookie banner: remove Shopify's banner, and keep consent regions set for every region where crumb is opt-in ([Shopify's settings](https://help.shopify.com/en/manual/privacy-and-security/privacy/customer-privacy-settings/privacy-settings)). Where no region requires consent, Shopify allows all purposes before a choice, and the bridge sends nothing until there is one. The theme file does not run on checkout pages; they rely on what the Customer Privacy API stored.

`tests/js/snippets/shopifyConsent.test.ts` runs the file against a fake `Shopify.customerPrivacy`.

## Shopware 6

The guide overrides `@Storefront/storefront/layout/meta.html.twig` and adds the tag after `{{ parent() }}` in the block `layout_head_meta_tags_charset`. That is the first block inside `<head>`, ahead of every Storefront script, and the charset declaration stays first. It needs a theme or plugin (`src/Resources/views/...`) or an app theme (`Resources/views/...`). Shopware's own notice is switched off under Settings, Basic information, "Use default cookie notification" (`core.basicInformation.useDefaultCookieConsent`).

## React and Next.js

- The tag is a plain synchronous `<script>` in `<head>` of the root layout, `pages/_document.tsx` or `index.html`. [`next/script` with `beforeInteractive`](https://nextjs.org/docs/app/api-reference/components/script) is documented to load before Next's own code without blocking hydration, with no promise about other scripts. The guide silences Next's `no-sync-scripts` lint rule on that line.
- Marked tags belong in server-rendered HTML. The runtime runs inert scripts when the page has been parsed and after a change of consent, so a `type="text/plain"` script that a client component adds later waits until the next change.
- The runtime edits marked tags in place or replaces them, which can happen before React hydrates; `suppressHydrationWarning` covers the changed attributes. Managed scripts avoid all of this.
