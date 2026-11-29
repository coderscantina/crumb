# 0018: Hosted crumb at consent.coderscantina.com, one host for app and banners

Status: Adopted by Mike on 2026-11-28

## Problem

Milestone 09 needs a domain for the hosted app and for the banner files that run on client sites.

## Constraints

- The URL in client snippets can never change once embedded.
- `crumb.dev` is for sale at a broker's price.

## Choice

Hosted crumb runs at `consent.coderscantina.com`. One CloudFront distribution sits in front of both: `/crumb/*` from the S3 bucket with the pointer function, everything else from the app's load balancer.

## Rejected alternatives

- A bought product domain: cost and a purchase for a free instance.
- A separate `cdn.` host: cleaner cookie separation, one more DNS name and certificate; the app's cookies are SameSite and are not sent with cross-site script loads anyway.
- The CloudFront default domain: an ugly URL that can never change.

## Consequences

- Milestone 09's edge template becomes one distribution with two origins.
- The open source project has no own domain; the GitHub README is its front page.

## Affected contracts

None directly.
