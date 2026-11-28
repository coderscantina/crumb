# 0013: Invite-only hosted signup with a DPA and fair-use limits

Status: Adopted by Mike on 2026-11-28

## Problem

Free public hosting makes Coder's Cantina the data processor for every site on it.

## Constraints

- Each team needs a DPA.
- Consent records can grow to millions of rows.

## Choice

Signup is by invite or waitlist approval. Signup includes a clickwrap DPA. Each team gets fair-use limits on projects and retained records, and records expire after the retention period.

## Rejected alternatives

- Open signup: abuse handling from day one.
- No consent records on hosted: avoids processor duties, drops a core feature.

## Consequences

- The limit numbers are open.
- The DPA text needs the same legal review as the DE and EN banner texts.

## Affected contracts

[Consent model: consent records](../contracts/consent-model.md#consent-records)
