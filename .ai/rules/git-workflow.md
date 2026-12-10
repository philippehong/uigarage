<!-- rule-meta
description: Git workflow conventions — branching & deployment flow, branch naming, commit messages, and pre-commit verification.
alwaysApply: true
-->

# Rule: Git Workflow

## Purpose

Consistent git practices prevent broken commits, confusing history, and deployment accidents. Follow these conventions for every commit and branch.

---

## Branch Naming

Use a prefix that describes the type of work, followed by a short kebab-case description:

| Prefix | When to use | Example |
|---|---|---|
| `feature/` | New functionality | `feature/bing-indexing-page` |
| `fix/` | Bug fix | `fix/session-expiry-redirect` |
| `refactor/` | Code improvement without behaviour change | `refactor/extract-attribution-service` |
| `chore/` | Tooling, config, dependencies | `chore/update-eslint-config` |
| `hotfix/` | Urgent production fix | `hotfix/stripe-webhook-500` |

- Never include AI tool or assistant names in branch names, including prefixes such as `codex/`, `claude/`, or `cursor/`. Name branches for the type of work and the change, regardless of which tool creates them.
- Keep branch names short (3-5 words max after the prefix).
- Never work directly on `main` or `production` — always use a feature branch.
- In Claude Code cloud sessions, ignore the auto-assigned `claude/*` branch: create the branch from `origin/main` with a prefix above, and push there.

---

## Branching & Deployment Flow

Three kinds of branches, each with exactly one job:

| Branch | Role | Deploys to |
|---|---|---|
| `main` | Source of truth. Every change lands here via PR from a feature branch. | Production |
| `staging` | Deploy-only integration branch. Merge here to test on the staging server. | Staging server (auto-deploy on push) |
| `feature/*`, `fix/*`, … | One branch per feature, per developer. Always branched from `main`. | — |

### Day-to-Day Workflow

1. **Branch from `main`** — never from `staging`:

   ```bash
   git checkout main && git pull
   git checkout -b feature/my-feature
   ```

2. **Work and push** your feature branch as usual.

3. **Test on staging** — merge your feature branch into `staging` and push. The push auto-deploys to the staging server:

   ```bash
   git checkout staging && git pull
   git merge feature/my-feature
   git push origin staging
   ```

4. **Ship to production** — open a PR from your **feature branch** into `main`. Staging is never the source of a production merge.

5. After the PR merges, delete the feature branch.

### Staging Is Disposable — Treat It That Way

`staging` exists only to be pushed to and deployed. That means:

- **It can be dirty.** It may contain experiments, half-finished features, and branches that will never reach production. That's fine — it's the point.
- **Never merge `staging` into `main`** (or into a feature branch). It contains other people's unreviewed and abandoned work. Production changes flow only `feature branch → main`.
- **Never branch from `staging`** — you'd inherit everyone else's in-progress work.
- **Never commit work directly on `staging`** (merge-conflict resolutions excepted). A commit that exists only on staging is lost at the next reset. If you find a bug while testing, fix it on the feature branch and re-merge.
- **It gets periodically reset.** When staging accumulates noise (dead experiments, recurring conflicts, drift from `main`), recreate it from `main`:

  ```bash
  git checkout main && git pull
  git push --force origin main:staging   # reset remote staging to main
  git branch -f staging main             # realign your local staging
  ```

  Announce the reset to the team first — everyone with a feature currently under test re-merges their branch into the fresh staging.
- **Merge conflicts on staging** are resolved in the merge commit on staging itself. Never "fix" a staging conflict by copying staging's code back into your feature branch.

---

## Commit Messages

### Format

```
<type>: <subject>

<body (optional)>
```

### Subject Line
- **Imperative mood**: "Add keyword tracking" not "Added keyword tracking" or "Adds keyword tracking".
- **Max 72 characters** — keep it scannable in `git log --oneline`.
- **Lowercase** after the type prefix.
- No period at the end.

### Type Prefixes
| Type | Meaning |
|---|---|
| `feat` | New feature |
| `fix` | Bug fix |
| `refactor` | Code change that doesn't add a feature or fix a bug |
| `style` | Formatting, whitespace, missing semicolons (no logic change) |
| `test` | Adding or updating tests |
| `docs` | Documentation only |
| `chore` | Build, deps, config changes |
| `perf` | Performance improvement |

### Body (optional)
- Explain **why** the change was made, not what was changed (the diff shows that).
- Wrap at 72 characters per line.
- Reference related issues if applicable.

### Examples

```
feat: add Bing URL submission tracking

Track submitted URLs and their indexing status in the bing_urls table.
Displays results in the new Indexing tab on the site settings page.
```

```
fix: prevent double form submission on workspace settings

Disable the save button while processing is true. Previously, rapid
clicks could trigger multiple Inertia POST requests.
```

---

## Pre-Commit Verification

Before creating a commit, verify:

1. **No debug code**: Remove `console.log`, `dd()`, `dump()`, `ray()`, `var_dump()`.
2. **No secrets**: Never commit `.env`, API keys, tokens, or credentials files.
3. **Lint passes**: `npm run lint` (frontend) and `./vendor/bin/pint --test` (backend).
4. **Types pass**: `npx tsc --noEmit` for TypeScript changes.
5. **Tests pass (both suites)**:
   - Backend: `php artisan test --filter=RelevantTestClass` (or full suite)
   - Frontend: `npm run test:unit` (or `npx vitest run path/to/file.test.ts`)
   - Shortcut: `npm run check` runs the full gate
6. **Tests exist**: Every behaviour change includes new or updated tests — see `.ai/rules/testing.md`.
7. **Only related changes**: Don't mix unrelated changes in one commit. If you fixed a bug while building a feature, make two separate commits.

---

## What NOT To Do

- **Never force-push to `main` or `production`**. If you need to fix a bad commit on main, revert it with a new commit. (`staging` is the one exception — force-resetting it from `main` is how it gets cleaned up, after announcing it to the team.)
- **Never commit generated files** (`node_modules/`, `vendor/`, `public/build/`, `bootstrap/cache/`).
- **Never commit IDE config** (`.idea/`, `.vscode/settings.json`). The `.cursor/rules/` directory IS committed — it's project-level AI guidance, not personal IDE config.
- **Never use `--no-verify`** to skip pre-commit hooks unless explicitly discussed and approved.
