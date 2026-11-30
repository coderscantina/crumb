# Platform integrations

What the install guide in the admin (a project's overview, `InstallGuide.vue`) tells people for platforms that need more than the tag. Checked against the vendors' docs and Shopware's `trunk` source on 2026-11-30, not against a live shop or app. None of it adds bytes or requests to the runtime.

## Shopify

A Shopify consent bridge exists on the parked branch `t3/finish-shopify-install-guide` and waits for a runtime change; it is not shipped.

## Shopware 6

The guide overrides `@Storefront/storefront/layout/meta.html.twig` and adds the tag after `{{ parent() }}` in the block `layout_head_meta_tags_charset`. That is the first block inside `<head>`, ahead of every Storefront script, and the charset declaration stays first. It needs a theme or plugin (`src/Resources/views/...`) or an app theme (`Resources/views/...`). Shopware's own notice is switched off under Settings, Basic information, "Use default cookie notification" (`core.basicInformation.useDefaultCookieConsent`).

## React and Next.js

- The tag is a plain synchronous `<script>` in `<head>` of the root layout, `pages/_document.tsx` or `index.html`. [`next/script` with `beforeInteractive`](https://nextjs.org/docs/app/api-reference/components/script) is documented to load before Next's own code without blocking hydration, with no promise about other scripts. The guide silences Next's `no-sync-scripts` lint rule on that line.
- Marked tags belong in server-rendered HTML. The runtime runs inert scripts when the page has been parsed and after a change of consent, so a `type="text/plain"` script that a client component adds later waits until the next change.
- The runtime edits marked tags in place or replaces them, which can happen before React hydrates; `suppressHydrationWarning` covers the changed attributes. Managed scripts avoid all of this.
