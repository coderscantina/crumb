# 0021: One consent across a project's subdomains

Status: Adopted by Mike on 2026-11-29

## Problem

A client with `shop.`, `blog.` and `www.` of one domain asks its visitors on every subdomain. The briefing had consent sharing across domains out of scope; the council review (round 1) found it costs parity with CookieFirst, which shares consent among related subdomains.

## Constraints

- No third-party cookies and no request to another site: the runtime stays first party.
- The consent record and beacon stay as they are; one choice is one record.

## Choice

A project can share consent across the subdomains of one registrable domain. The project setting names the parent domain (for example `example.com`); the runtime then writes its `crumb` cookie with `Domain=example.com`, so every subdomain reads the same choice. Different registrable domains (`example.com` and `example.de`) still ask separately. Off by default.

## Rejected alternatives

- Cross-site sync through an iframe or a crumb-hosted cookie: third-party storage that browsers block and regulators frown on.
- Sharing across different registrable domains with URL parameters: leaks the consent ID into URLs.

## Consequences

- An additive, optional field in the published config; schema major stays 1.
- The localStorage mirror is per origin, so the cookie is the source of truth when sharing is on.

## Affected contracts

[Consent model](../contracts/consent-model.md)
