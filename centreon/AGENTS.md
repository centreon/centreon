# AGENTS.md

## Project

Centreon is an open-source IT monitoring platform. This directory holds Centreon Web: the UI and
REST API used to configure monitoring and view real-time status and performance data.

## Priority of instructions

ADRs > repository docs (`ARCHITECTURE.md`, guides, glossaries, `.claude/rules/`) > Centreon dotfiles > personal files.
On conflict, follow the higher one and flag it. Safety rules (no force push, no secrets, no hook bypass) always apply.

## Branches and commits

- Branch from `develop`, or from a `dev-YY.MM.x` branch for a fix to a maintained version.
- Every PR is linked to a Jira ticket by a maintainer (key in the branch name or the PR description).
- Commits follow Conventional Commits, scoped to the area touched (`fix(web): …`, `feat(api): …`);
  use `enh` for enhancements to existing features.
- In a PR or a review, say what ran, what did not, and what could not be seen (a rendered UI, a CI-only
  job). Mark the rest as unverified.
- Enable the gitleaks hooks once with `git config core.hooksPath .githooks`; never bypass them with `--no-verify`.

## Documentation

- [ARCHITECTURE.md](ARCHITECTURE.md): codebase layout and architecture.
- ADR index — read the relevant records before designing or reviewing code:
  [PHP](doc/php/adr/index.md), [frontend](doc/front/adr/index.md).
- Glossary — the team's definitions; use them when naming code:
  [PHP](doc/php/glossary.md), [frontend](doc/front/glossary.md).
- API reference: `doc/API/`.
- [Documentation guide](doc/documentation.md) — read it before changing anything under `doc/` or any `ARCHITECTURE.md`.
