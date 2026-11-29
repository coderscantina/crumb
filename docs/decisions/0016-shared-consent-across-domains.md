# 0016: Shared consent across a project's domains

Status: Proposed

## Problem

One project often runs on several hosts: `www.example.com` and `shop.example.com`, or `example.de` and `example.at`. Without sharing, each host has its own `crumb` cookie, so a visitor answers the banner once per host. CookieFirst and others share the choice. Two different cases need two different mechanisms, and one of them has a privacy cost.

## Constraints

- The consent cookie is first party. A browser only shares a cookie across hosts through its `domain` attribute, and refuses that attribute on a public suffix (`com`, `co.uk`, `github.io`).
- Separate registrable domains cannot share a cookie at all. The only client-side channel between them without a third-party server is the URL of a link.
- The consent ID is a pseudonymous identifier (consent model, consent beacon): it links a visitor's choice to the consent record that holds the truncated network and browser family.
- The loader runs on every page view, so code for an opt-in feature costs every project.

## Choice

Both are optional properties of `$defs/Sharing` in the published config. Adding optional properties is a compatible change within schema 1, so no version decision is needed.

1. Subdomains, `sharing.cookieDomain`: the runtime stores the cookie with `domain=<cookieDomain>` on hosts under it, and host-only elsewhere. The control plane accepts only a parent of (or equal to) one of the project's domains, and never a public suffix, checked against the bundled Public Suffix List. Off by default. No privacy trade-off beyond what the cookie already is: the same visitor, the same site owner. Recommended: adopt as built.
2. Separate domains, `sharing.handoff` (link handoff): when the project turns it on, the runtime adds `?crumb=<stored choice>` to links that lead to another of the project's listed domains, at click or open-in-new-tab. The target runtime adopts the choice when it is newer than its own and the referrer is another listed domain, writes it as its own cookie, and removes the parameter with `history.replaceState`. Hosts that share the cookie domain get no parameter. No beacon is sent for an adopted choice; the record from the original choice already has that consent ID.

The trade-off of the handoff: the consent ID and the choice travel in the URL. They reach the target's server access logs, any analytics or tag that reads the landing URL before `replaceState` runs (a tag in `<head>` before crumb, or server-side tracking), CDN logs, and the browser history of the source page's link. Anyone who sees the ID can quote it to look up the record of that visitor. The referrer check stops a third-party page from setting a visitor's consent with a crafted link, but a visitor with `Referrer-Policy: no-referrer` on the source site gets no handoff and sees the banner again.

Recommended: ship link handoff off by default, as built, and keep it opt-in per project with the warning shown next to the switch. Recommend the cookie domain wherever the hosts share a registrable domain, and accept the second banner on truly separate domains unless the client asks for one choice across them.

## Rejected alternatives

- A third-party cookie or iframe on the crumb install that all domains read: blocked by Safari and Firefox, and on its way out in Chromium. It also makes crumb a cross-site tracker.
- A server-side lookup by consent ID: needs the ID in the URL anyway and adds a request on every page view.
- Handoff on by default: puts a pseudonymous ID into every cross-domain link of every project that lists two domains, without the site owner deciding it.
- Hashing or encrypting the parameter: the target must recover the choice and the ID, so whoever has the URL can replay it. It hides nothing that matters.

## Consequences

- The link handoff adds about 300 B gzipped to the loader of every project, used or not. If Mike adopts it, it can move into a snippet the publisher inlines only on handoff projects, the way the TCF stub is, at the cost of a second build output and a manifest entry.
- `resources/data/public-suffix-list.dat` (MPL-2.0) ships with the app and needs a refresh now and then; it is listed in NOTICE.
- The admin shows the cookie domain and the handoff switch in the project settings, with the trade-off in the hint.

## Affected contracts

[Consent model](../contracts/consent-model.md), `$defs/Sharing` in [schema.v1.json](../contracts/schema.v1.json).
