<!-- rule-meta
description: Before writing or modifying ANY code, AI MUST run through this pre-flight checklist. Do NOT skip steps.
alwaysApply: true
-->

# Rule: Pre-Flight Checklist

## Purpose

Before writing a single line of code, AI MUST complete this checklist to avoid re-solving known issues, duplicating existing patterns, or introducing inconsistencies. This saves hours of wasted debugging and rework.

## The Checklist

### 1. Check Lessons Learned

Search the relevant `.ai/rules/lessons-*.md` file(s) for keywords related to the task.

- Working on a controller? Check `.ai/rules/lessons-laravel.md`
- Touching a React component? Check `.ai/rules/lessons-react.md`
- Dealing with Stripe webhooks? Check `.ai/rules/lessons-stripe.md`
- Building or changing a Filament admin page? Check `.ai/rules/lessons-filament.md`
- Not sure? Check `.ai/rules/lessons-general.md`
- Destructive DB/Docker commands? Check `.ai/rules/destructive-db-commands.md`

**If a matching entry exists**, reference it in the plan and follow the documented fix/pattern. Do NOT rediscover the same issue.

### 2. Scan for Existing Patterns

Before creating anything new, search the codebase for similar implementations:

- **New controller?** → Check how existing controllers handle auth, validation, and Inertia responses. Match the pattern.
- **New React component?** → Look at similar components for structure, prop patterns, and shared UI components already in use.
- **Any UI change (page, component, styling)?** → Read `DESIGN.md` at the repo root first. It is the single source for tokens, layout, components and states.
- **New service class?** → Check if a related service already exists that could be extended instead of creating a new one.
- **New migration?** → Check existing table structures and naming conventions.
- **New API integration?** → Check how existing integrations (Stripe, Anthropic) handle auth, error handling, and rate limiting.

**Ask yourself:** "Does something like this already exist in the codebase?" If yes, follow its conventions.

### 3. Identify Side Effects

Before modifying existing code, list anything that could break:

- What other files import or depend on this?
- Will this change affect any existing tests?
- Does this touch shared components used on multiple pages?
- Could this impact the JS snippet behaviour on customer sites?
- Does this affect Stripe webhooks or payment flows?

**If side effects exist**, mention them in the plan BEFORE writing code.

### 3a. Unreleased Feature? It Needs a Release Flag

If the change adds something customer-facing that not every customer should get yet (a page, section, nav item, email, API or scheduled job), it ships behind a release flag. Never behind `isSuperadmin()`. Follow `.ai/rules/feature-flags.md`: flag class, `flag:` middleware on every route, `useFlag()` in React, tests with the flag on and off.

### 3b. Destructive Commands

Never run `migrate:fresh`, `migrate:refresh`, `db:wipe`, or `docker compose down -v` without explicit user approval. Use `php artisan test` for tests (targets the `testing` database). See `.ai/rules/destructive-db-commands.md`.

### 4. Confirm the Approach

Before writing code, present a short plan:

```
Here's my approach:
- What I'm going to do: [brief description]
- Pattern I'm following: [reference to existing similar code]
- Known gotchas: [anything from lessons-learned files]
- Side effects to watch: [list or "none"]
- Release flag: [flag name, or "not needed" and why]
- Backend tests I'll write: [PHPUnit scenarios — happy, validation, auth]
- Frontend tests I'll write: [Vitest scenarios — render, interactions, edge cases]

Good to proceed?
```

Wait for confirmation before writing code. Skip confirmation only if the task is trivially small (fixing a typo, adjusting a Tailwind class, etc.).

## When To Skip

You may skip steps 2-4 (but NEVER step 1) for:
- Fixing a typo or copy change
- Adjusting a single Tailwind class
- Adding a comment
- Any change under 5 lines that doesn't affect logic
