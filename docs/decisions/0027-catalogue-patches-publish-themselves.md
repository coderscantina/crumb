# 0027: Catalogue patches publish themselves

Status: Adopted by Mike on 2026-12-02

## Problem

Every service in the catalogue has a version ([managed scripts](../managed-scripts.md#catalogue-versions)), and crumb applies newer minor and patch versions to a project's draft. A wrong retention or a dead privacy policy link then stays in front of visitors until someone publishes the project, which on a finished site can take months.

## Choice

- A patch version publishes by itself, as a system publication without the client's approval, like a new vendor list ([0023](0023-tcf-certification-choices.md)). A patch corrects what the banner says about a service and adds no host, cookie, storage key or Consent Mode signal.
- Only for services set to "Update automatically", and only when the project has nothing else waiting: the draft is what is live, and no request waits for the client. Otherwise the patch goes into the draft and out with the next publish.
- Never when visitors would be asked again, or when something blocks the project's publish.
- The runtime of the live version stays, so an upgrade of crumb never reaches visitors this way.
- Minor versions go into the draft and wait for a person. Major versions wait for a person before they reach the draft.
- Test environments follow the same rule, each on its own.
- The publication history says "Published by crumb" and which service went to which version. No mail and no inbox entry.

## Rejected alternatives

- Drafts only: safe, but corrections arrive late or never.
- Minor versions too: they add hosts and cookies, which change what a site blocks and what its visitors read. The agency and its client should see that first.
- Publishing the patch on top of the live version while the draft holds other edits: needs a second way to compile a project, for a case the next publish settles.
- A notification for each patch: an agency with 50 projects would get 50 for one corrected link.

## Consequences

- A patch replaces a name, vendor or privacy policy link changed by hand with the catalogue's, without review. Whoever words these differently sets the service to "Update by hand".
- A patch never brings back a host or cookie that was removed by hand. A minor version does, in the draft.
- An upgrade that changes shipped texts or script templates makes a project's draft differ from what is live. Its patches wait until someone publishes it once.
- The part of the version an editor raises now decides whether a change goes live unseen. `services.lock.json` enforces a new version, not the right part.
