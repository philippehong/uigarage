<!-- rule-meta
description: Post-edit verification — AI must check its own work before considering any task done.
alwaysApply: true
-->

# Rule: Verify Your Work

## Purpose

Writing code that follows conventions is not enough — it must also **compile, lint, and pass tests**. After making substantive changes, AI MUST verify the code works before moving on. This is the single most important rule for preventing errors.

---

## When This Applies

After ANY code change that:
- Modifies logic (not just comments or whitespace)
- Adds or removes imports
- Changes function signatures or prop types
- Adds new files or components
- Modifies database migrations or model relationships

**Skip verification only for:** single-line copy changes, comment-only edits, Tailwind class adjustments with no logic impact.

---

## Frontend Verification (TypeScript / React)

After editing `.ts` or `.tsx` files, run these checks **in order**:

### 1. Type Check
```bash
npx tsc --noEmit
```
This catches type mismatches, missing imports, incorrect prop types, and undefined variables. Fix ALL errors before proceeding.

### 2. Lint
```bash
npm run lint
```
This catches ESLint violations (import order, consistent type imports, hooks rules, etc.). Fix errors; warnings should be addressed if introduced by the current change.

### 3. Unit Tests (Vitest) — MANDATORY
```bash
npm run test:unit
```
Or run the specific test file you added/changed:
```bash
npx vitest run path/to/YourComponent.test.tsx
```
Every logic change in `.ts`/`.tsx` must have or update a co-located test. See `.ai/rules/testing.md`.

### 4. Format Check (optional, low priority)
```bash
npm run format:check
```
Run only if making broad changes across multiple files.

---

## Backend Verification (PHP / Laravel)

After editing `.php` files, run these checks **in order**:

### 1. Static Analysis
```bash
./vendor/bin/phpstan analyse --memory-limit=512M
```
This catches type errors, undefined methods, incorrect return types, and dead code. Fix ALL errors before proceeding.

### 2. Code Style
```bash
./vendor/bin/pint --test
```
If it reports issues, run `./vendor/bin/pint` to auto-fix, then verify the fixes are correct.

### 3. Tests (PHPUnit) — MANDATORY
```bash
php artisan test --filter=RelevantTestClass
```
Run the test class most closely related to the changed code. If unsure which test to run, check `tests/Feature/` for a file matching the controller or service name.

**If no test exists for your change, write one before marking the task complete.** This is not optional — see `.ai/rules/testing.md`.

---

## Full-Stack Changes

When a change touches both PHP and TypeScript (e.g. changing an Inertia controller response AND its React page):

1. Run **all** frontend checks (tsc, lint, **Vitest**)
2. Run **all** backend checks (PHPStan, Pint, **PHPUnit**)
3. Confirm the PHP feature test's `assertInertia` props match the React page's props interface

Type mismatches between backend data and frontend interfaces are the most common source of runtime bugs in this codebase. Both sides need tests — see `.ai/rules/testing.md`.

---

## What To Do When Checks Fail

1. **Read the error message carefully.** Most failures have an obvious fix.
2. **Fix the root cause**, not the symptom. Don't add `@ts-ignore` or `as any` to silence a type error — fix the type.
3. **Re-run the failing check** after fixing to confirm the error is resolved.
4. **If a pre-existing error appears** (not caused by your change), note it but don't fix it unless asked — focus on not introducing NEW errors.

---

## The Rule

**Never consider a task complete until all relevant checks pass, tests are written for the change, and no new errors are introduced.**
