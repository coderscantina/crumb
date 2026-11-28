# Security policy

crumb is a cookie consent platform for agencies. The banner runtime runs on our users' client websites, and the control plane stores consent records and manages teams, clients, and projects in isolated tenants. We treat the banner runtime, consent record integrity, tenant isolation, the scanner worker, and release integrity as security-sensitive areas.

## Supported versions

Security fixes are guaranteed for the latest CalVer release published on the `main` branch. Older releases do not receive backported security patches. Users are encouraged to stay on the latest release. This applies to the control plane and to the `@crumb-consent/runtime` npm package.

| Release | Status        |
| ------- | ------------- |
| Latest  | Supported     |
| Older   | Not supported |

## Reporting a vulnerability

**Do not open a public GitHub issue for an unpatched vulnerability.**

Report suspected security issues through one of the following channels (in order of preference):

1. **GitHub Security Advisories**: use the private reporting feature:
   [Submit a security advisory](../../security/advisories/new)

2. **Email**: `security@coderscantina.com`
   Subject line: `crumb security report`

Please include as much of the following as possible:

- crumb version (CalVer release tag) and, for the banner runtime, the `@crumb-consent/runtime` version
- Environment: self-hosted or managed, PHP version, database engine, browser for runtime issues
- Affected component (banner runtime, control plane, scanner, TCF, consent records, tenant isolation, etc.)
- Reproduction steps or proof of concept
- Impact summary: what data or access is at risk and for whom (the agency, its clients, or visitors of client websites)
- Your estimated CVSS 3.1 score (optional, we may adjust)

We do not require a CVE request from reporters. We handle that as part of the advisory process.

## Response expectations

- Acknowledgement within **72 hours**.
- Status update within **14 calendar days** if a fix is not yet available.
- We coordinate public disclosure after a fix or mitigation is ready.
- Credit is given to reporters in the advisory and release notes (with your consent).

## Disclosure policy

Once a fix is prepared:

1. A patch release is issued (tagged with the current CalVer). Runtime fixes are also published to npm.
2. Release notes include a high-level warning that a security issue was addressed.
3. Detailed disclosure is delayed 2 to 8 weeks depending on severity, giving operators time to upgrade.
4. The GitHub Security Advisory and CVE (if applicable) are published after the waiting period.

Please contact us before any public disclosure to avoid releasing information before operators can patch.

## What we consider a security issue

Examples of security-relevant issues:

- XSS or HTML injection in the banner runtime, including through banner text, translations, or configuration served to client websites
- Content Security Policy problems: a runtime that needs `unsafe-inline` or `unsafe-eval`, or that can be made to load scripts from unintended origins
- Consent record integrity: forged, altered, deleted, or backdated consent records, or consent state that differs from what the visitor chose
- Consent signals that are sent wrongly, such as Google Consent Mode v2 or TCF strings granting more than the visitor accepted
- Tenant isolation bypass (accessing another team's, client's, or project's data)
- Authentication or session bypass, and authorization flaws (privilege escalation, missing permission checks)
- Scanner worker issues: SSRF, access to internal networks, command or script injection through scanned pages, and escape from the browser sandbox
- Injection vulnerabilities (SQL, command, template)
- Insecure direct object references, and unsafe file handling
- Sensitive data exposure (API keys, tokens, visitor data in consent records)
- Release or package integrity issues (tampered artifacts, a compromised npm package, supply chain)

## What usually does not qualify

The following are typically normal bugs or feature requests rather than security issues:

- Cosmetic UI defects
- Performance issues without a plausible security impact
- A consent banner that is not legally sufficient for your jurisdiction (crumb is a tool, not legal advice)
- Misconfiguration by an authorized administrator that is documented behavior
- Dependency version bumps (unless they introduce a new vulnerability surface in crumb)
- End-of-life environment compatibility (unsupported PHP or database versions)

If you are unsure whether something qualifies, report it privately first. We would rather triage a non-issue than miss a real one.

## Security-focused areas

The project pays particular attention to:

- **Banner runtime**: output escaping, strict CSP compatibility, no inline script or eval, a small and auditable dependency surface
- **Consent records**: integrity and tamper resistance of stored consent, minimal visitor data
- **Tenant isolation**: team, client, and project scoping on every query and job
- **Authentication and authorization**: API token validation, role checks, team membership
- **Scanner worker**: network egress limits, browser sandboxing, handling of untrusted page content
- **Job and queue security**: data passed to background jobs, progress reporting
- **Release integrity**: CalVer tagged releases, signed commits, npm provenance for `@crumb-consent/runtime`

## Other platforms

We do not monitor third-party vulnerability disclosure platforms. All reports must come through GitHub Security Advisories or `security@coderscantina.com`. Direct messages to maintainers on other channels (especially social media) are not a supported reporting path.
