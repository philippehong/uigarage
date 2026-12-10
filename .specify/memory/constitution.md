# UI Garage Constitution

The binding rules for this repository live in `.ai/rules/`, which
`scripts/sync-ai-rules.sh` copies into `CLAUDE.md` and `.cursor/rules/`. This
constitution is the short list of non-negotiables every Spec Kit plan is
checked against. Each principle links to the rule file that holds the detail.

## Core Principles

### I. Tests Ship With the Change (NON-NEGOTIABLE)

Every behaviour change MUST include its PHPUnit and/or Vitest tests in the same
change, and a bug fix MUST start with a test that fails on the current code.
Details: [.ai/rules/testing.md](../../.ai/rules/testing.md).

### II. Validate Every Input, Scope Every Query

Every write MUST validate through a Form Request. Anything private (collections,
billing, API tokens) MUST be scoped to its owner or checked by a Policy. Clean
HD files MUST never reach a visitor or free account. Details:
[.ai/rules/security.md](../../.ai/rules/security.md).

### III. Self-Documenting Code

Every file MUST open with a table-of-contents comment and every logical section
MUST say what it does and why. Details:
[.ai/rules/coding-standards.md](../../.ai/rules/coding-standards.md).

### IV. Feature Branch to Main, Verified Before Commit

All work happens on a `feature/`, `fix/`, `refactor/`, `chore/` or `hotfix/`
branch from `main` and reaches production through a pull request. Details:
[.ai/rules/git-workflow.md](../../.ai/rules/git-workflow.md).

### V. Local Data Is Never Disposable

`migrate:fresh`, `migrate:refresh`, `db:wipe` and `docker compose down -v` MUST
NOT run on the `uigarage` database without explicit approval. Details:
[.ai/rules/destructive-db-commands.md](../../.ai/rules/destructive-db-commands.md).

### VI. Nothing Publishes Without Review

No captured website, page or section is public until an Admin or Editor
approves it in the Filament review queue. Pipeline code MUST NOT write
`published` directly.

### VII. One Design System

UI follows [DESIGN.md](../../DESIGN.md): semantic tokens only, one primary
action per view, pills for controls, all four data states.

## Source of Truth

- `.ai/rules/` is canonical. Edit there and run `./scripts/sync-ai-rules.sh`.
  Never edit `CLAUDE.md`, `AGENTS.md` or `.cursor/rules/*.mdc` by hand.
- Search `.ai/rules/lessons-*.md` before any task, and log non-obvious fixes there.
- Spec Kit artifacts in `specs/NNN-name/` say what to build. They never override
  these rules.

## Quality Gates

- Done means `npm run check` passes: types, lint, Vitest, Vite build, Pint,
  PHPStan and PHPUnit.
- `/speckit-tasks` output MUST include test tasks for every behaviour change.

## Governance

Amend the rule file first, sync, then run `/speckit-constitution`. Both land in
one pull request. MAJOR for removing a principle, MINOR for adding one, PATCH
for wording.

**Version**: 1.0.0 | **Ratified**: 2026-12-10 | **Last Amended**: 2026-12-10
