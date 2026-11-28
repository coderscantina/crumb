# Contributing to crumb

Thank you. Whether you're fixing a typo, squashing a bug, or shipping a whole new feature, every contribution makes crumb better for the agencies and visitors who depend on it. We're glad you're here.

This guide gets you from zero to merged PR.

---

## Table of contents

- [Code of conduct](#code-of-conduct)
- [Ways to contribute](#ways-to-contribute)
- [Getting started](#getting-started)
- [Commit messages with gitmoji](#commit-messages-with-gitmoji)
- [AI-assisted contributions](#ai-assisted-contributions)
- [Pull request process](#pull-request-process)
- [Code style](#code-style)
- [Reporting bugs](#reporting-bugs)
- [Suggesting features](#suggesting-features)

---

## Code of conduct

We expect everyone in this community to be kind, patient, and constructive. Harassment, gatekeeping, and dismissiveness have no place here. Treat people the way you'd want to be treated on a bad day. The full text lives in [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).

Violations can be reported to [hello@coderscantina.com](mailto:hello@coderscantina.com).

---

## Ways to contribute

You don't have to write code to make a difference:

- **Report a bug**: even a well-written issue saves someone hours of guesswork
- **Improve docs**: spotted something confusing or missing? Fix it
- **Answer questions**: help others in [GitHub Discussions](https://github.com/coderscantina/crumb/discussions)
- **Review pull requests**: feedback from fresh eyes is invaluable
- **Translate**: crumb ships 24 EU languages, and native speakers catch what machines miss
- **Write code**: bug fixes, features, performance improvements, tests

---

## Getting started

crumb is at the start. The repo currently holds docs only. The development setup (requirements, install steps, and how to run the control plane, banner runtime, and scanner) arrives with milestone 02. Until then, read [docs/README.md](docs/README.md) for the project brief, decisions, and milestones.

Once the setup lands, this section will list the exact commands. We don't document commands that don't exist yet.

### Create a branch

Use a short, descriptive name:

```bash
git checkout -b fix/banner-focus-trap
git checkout -b feat/tcf-vendor-list-refresh
```

Prefixes: `feat/`, `fix/`, `docs/`, `refactor/`, `test/`, `chore/`

Make your changes, then open a PR.

---

## Commit messages with gitmoji

We use **[Gitmoji](https://gitmoji.dev/)** for all commit messages. This keeps the git log scannable.

### Format

```
<emoji> <short description in present tense>

[optional body]

[optional footer: closes #issue, co-authors, etc.]
```

### Rules

- Start every commit with exactly one gitmoji
- Use the **imperative, present tense**: "Add feature" not "Added feature"
- Keep the subject line under **72 characters**
- Separate subject from body with a blank line

### Common emojis

| Emoji | Use for                  |
| ----- | ------------------------ |
| ✨    | New feature              |
| 🐛    | Bug fix                  |
| 📝    | Documentation            |
| ♻️    | Refactoring              |
| 🎨    | Code style / structure   |
| ⚡️    | Performance improvement  |
| 🔒    | Security fix             |
| 🧪    | Adding tests             |
| 🏗️    | Architectural change     |
| 🌐    | Internationalization     |
| 🔧    | Config / tooling         |
| 🚀    | Deployment / infra       |
| 🩹    | Minor / non-critical fix |
| 🗑️    | Removing code or files   |
| 🔥    | Removing dead code       |
| 💄    | UI / style changes       |
| 🚸    | UX improvement           |
| 💬    | Text / copy changes      |

Full reference: [gitmoji.dev](https://gitmoji.dev/)

### Examples

```
✨ Add opt-out default for US state regions

Regions can now choose opt-in or opt-out. Opt-out regions
load scripts until the visitor declines.

Closes #42
```

```
🐛 Fix banner focus trap skipping the reject button
```

```
📝 Document AI disclosure requirements in CONTRIBUTING
```

Commits that do not follow this format will be asked to revise before merging.

---

## AI-assisted contributions

We welcome AI-assisted contributions. Using Copilot, Claude, GPT, Cursor, or similar tools to help write code, tests, or docs is fine. Be transparent about it.

### What we ask

**1. Disclose AI usage in your PR description.**

If any part of your contribution was meaningfully shaped by an AI tool, say so. A single line is enough:

```
> AI assistance: Used Claude to draft the initial Consent Mode v2 mapping, then reviewed and adjusted manually.
```

You don't need to disclose autocomplete suggestions or minor one-liners. The spirit of this rule: if you'd credit a human pair-programmer, credit the AI.

**2. Understand what you're submitting.**

You are responsible for the code in your PR, not the model that helped generate it. Before opening a PR, make sure you can explain what the code does, why it's correct, and how it was tested. If you can't, keep iterating.

**3. Do not submit AI output verbatim without review.**

AI-generated code often looks plausible but contains subtle bugs, security issues, or violations of project conventions. Review everything. Run the tests. Read the diff. This matters more than usual here: crumb runs on other people's websites and handles consent records.

**4. No hallucinated dependencies.**

Double-check that every package, function, or API reference in AI-generated code actually exists at the version we use. Phantom imports are a common failure mode. The banner runtime has a strict size budget, so a new dependency there needs a good reason.

### Why we have this policy

AI tools are useful and we don't want to pretend otherwise. But transparency builds trust with maintainers, reviewers, and the community that relies on this codebase. A brief disclosure costs you nothing and tells everyone that you took the time to review what you're shipping.

---

## Pull request process

1. **Open a draft PR early** if you want early feedback. You don't need to finish before asking questions
2. **Fill in the PR template**: describe what changed and why, not just what the diff shows
3. **Link related issues** with `Closes #123` or `Relates to #456`
4. **Keep PRs focused**: one logical change per PR is easier to review and easier to revert if something goes wrong
5. **Respond to review comments**: maintainers put time into feedback, so engage with it
6. **Squash noise commits** before merge: "fix typo", "oops", "try again" commits should be folded in

A PR is ready to merge when:

- All CI checks pass
- At least one maintainer has approved
- Conversations are resolved

---

## Code style

Linters and formatters are set up with the code in milestone 02. Until then, follow these rules.

### PHP (Laravel)

- Follow [PSR-12](https://www.php-fig.org/psr/psr-12/)
- Tenant scoping (team, client, project) is not optional on any query

### TypeScript / Vue

- Strict TypeScript, no `any`
- Vue components use the Composition API with `<script setup>`
- The banner runtime is vanilla TypeScript with no framework and stays under 6 KB gzipped. Check the bundle size before you push

### General

- Write code for the next person, not just the computer
- Leave things cleaner than you found them
- Avoid over-engineering: simple and correct beats clever and fragile

---

## Reporting bugs

A good bug report lets someone reproduce the problem without having to guess. Please include:

- **crumb version** (or commit SHA), and the `@crumb-consent/runtime` version for banner issues
- **Affected part**: banner runtime, control plane, scanner, TCF, translations, or self-hosting
- **Environment**: browser for runtime issues, PHP version, database, and OS for the rest
- **Steps to reproduce**: be specific
- **Expected behavior**
- **Actual behavior**
- **Logs or screenshots** if relevant, without personal data

Open a bug report in [GitHub Issues](https://github.com/coderscantina/crumb/issues/new/choose). For security problems, follow [SECURITY.md](SECURITY.md) instead.

---

## Suggesting features

Feature requests are welcome. Before opening one, check [existing discussions](https://github.com/coderscantina/crumb/discussions) and issues to avoid duplicates.

A good feature request explains:

- The problem you're trying to solve (not just the solution you have in mind)
- Who benefits and how
- Whether you'd be willing to help implement it

Start a conversation in [GitHub Discussions](https://github.com/coderscantina/crumb/discussions). Features that gain community traction move up the priority list.

---

## Questions?

If you're unsure about anything (scope, approach, conventions), ask before you invest time writing code. Open a discussion or leave a comment on the relevant issue.

We'd rather answer a question upfront than ask you to rewrite a PR.
