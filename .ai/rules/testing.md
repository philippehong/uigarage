<!-- rule-meta
description: Mandatory backend AND frontend tests for every change. No feature ships without tests. NON-NEGOTIABLE.
alwaysApply: true
-->

# Rule: Mandatory Testing (Backend + Frontend)

## Purpose

Every change that affects behaviour MUST ship with tests on **both** sides when applicable. Tests are not a follow-up task — they are part of the implementation. A task is **not done** until tests exist, pass locally, and would pass CI.

**CI runs both suites on every PR:**
- Backend: `php artisan test` (PHPUnit, `testing` database)
- Frontend: `npm run test:unit` (Vitest)

---

## When This Applies (Everything)

| Change type | Backend tests | Frontend tests |
|-------------|---------------|----------------|
| New/edited controller, middleware, policy | **Required** | N/A unless paired Inertia page changed |
| New/edited service, job, command, model logic | **Required** | N/A |
| New/edited form request / validation | **Required** | Mirror validation UX if frontend validates too |
| New/edited Inertia page or React component with logic | **Required** (feature test for props + HTTP) | **Required** |
| New/edited `resources/js/lib/` or `hooks/` utility | N/A | **Required** |
| Bug fix | **Required** (failing test first) | **Required** if bug was in frontend |
| Refactor with same behaviour | Update existing tests | Update existing tests |
| Full-stack feature (PHP + React) | **Required** | **Required** |

### Narrow Exemptions (no new tests)

Only skip writing tests when **all** of these are true:
- Copy/text change only, OR
- Comment-only change, OR
- Pure Tailwind class tweak with zero logic impact, OR
- Generated/vendor files

If unsure, write the test.

---

## Definition of Done

Before marking any task complete, verify:

1. **Tests written** for every behaviour you added or changed
2. **Backend tests pass:** `php artisan test --filter=RelevantTestClass`
3. **Frontend tests pass:** `npm run test:unit` (or `--filter` pattern if added)
4. **No regressions** in unrelated suites when practical

Full local gate (matches CI intent):

```bash
npm run check
```

---

## Backend Testing — PHPUnit (Laravel)

### File Conventions

| Source | Test file |
|--------|-----------|
| `app/Http/Controllers/Inertia/FooController.php` | `tests/Feature/Http/Controllers/Inertia/FooControllerTest.php` |
| `app/Services/FooService.php` | `tests/Unit/Services/FooServiceTest.php` |
| `app/Models/Foo.php` (scopes, helpers) | `tests/Unit/Models/FooTest.php` |
| `app/Http/Requests/StoreFooRequest.php` | `tests/Feature/Http/Requests/StoreFooRequestTest.php` or validation cases in controller test |
| `app/Jobs/FooJob.php` | `tests/Feature/Jobs/FooJobTest.php` or `tests/Unit/Jobs/FooJobTest.php` |
| `app/Policies/FooPolicy.php` | `tests/Unit/Policies/FooPolicyTest.php` |

Mirror the `app/` path under `tests/Feature/` or `tests/Unit/`.

### Minimum Coverage Per Layer

**Controller action (Feature test) — all three required:**
1. **Happy path** — correct input → expected status, redirect, Inertia component, and DB state
2. **Validation** — missing/invalid fields → 422 with correct error keys
3. **Authorization** — unauthenticated → redirect/401; wrong user/invitee → 403/404 per policy

**Inertia controllers — additionally assert:**
- `->assertInertia(fn ($page) => $page->component('Pages/...')->has('propName'))`
- Props match the React `interface` (shape and types)
- Flash messages on success/error paths

**Service / job (Unit or Feature):**
- Core business logic, edge cases, and error paths
- External APIs: mock HTTP; never hit real Anthropic, Stripe or capture targets in unit tests

**Bug fixes:**
1. Write a test that **fails** on the current code
2. Fix the bug
3. Confirm the test passes

### Test Structure

Every test method: **Arrange → Act → Assert** with section comments:

```php
public function test_user_can_create_a_site(): void
{
    // Arrange — set up the world
    $user = User::factory()->create();

    // Act — perform the action
    $response = $this->actingAs($user)->post('/sites', [
        'domain' => 'example.com',
    ]);

    // Assert — verify the outcome
    $response->assertRedirect();
    $this->assertDatabaseHas('sites', [
        'domain' => 'example.com',
        'user_id' => $user->id,
    ]);
}
```

### Backend Rules

1. **Feature tests for every controller action.** No endpoint ships without happy path + validation + auth.
2. **Unit tests for every service method with logic.** If it belongs in a service, it gets tested.
3. **Use factories.** Never hardcode IDs or rely on existing DB state.
4. **Name tests descriptively.** `test_invitee_cannot_access_billing_settings` not `test_billing`.
5. **Don't test framework code.** Test YOUR rules, messages, and business logic.
6. **Use `php artisan test`** — targets the `testing` database via `phpunit.xml`. Never `migrate:fresh` on `uigarage` to fix tests.

---

## Frontend Testing — Vitest (Mandatory)

Frontend tests are **required**, not optional. Use **Vitest**. For React components and pages, use **@testing-library/react** and **@testing-library/user-event** (install if missing).

### File Conventions

Co-locate tests next to source:

| Source | Test file |
|--------|-----------|
| `resources/js/Pages/Settings/Analytics.tsx` | `resources/js/Pages/Settings/Analytics.test.tsx` |
| `resources/js/Components/Sites/AddWebsiteModal.tsx` | `resources/js/Components/Sites/AddWebsiteModal.test.tsx` |
| `resources/js/lib/domain.ts` | `resources/js/lib/domain.test.ts` |
| `resources/js/hooks/useFoo.ts` | `resources/js/hooks/useFoo.test.ts` |

Pattern: `{filename}.test.ts` or `{filename}.test.tsx` in the same directory.

### What To Test

**Pages (`resources/js/Pages/`) — minimum:**
- Renders without crash for representative props (including empty states)
- Conditional UI (feature flags, `auth.can_*`, empty lists, loading/error states)
- User interactions that change local state (tabs, toggles, dialogs)
- Form flows: field validation display, submit disabled while `processing`, error handling

**Components with logic — minimum:**
- Props-driven rendering branches
- Callbacks fire with correct arguments
- Accessibility-critical behaviour (labels, `aria-*`, disabled states)

**Utilities (`lib/`, pure helpers) — minimum:**
- Happy path + edge cases + invalid input
- Extract complex logic from components into testable functions when it simplifies coverage (see `AnalyticsChart.test.ts`, `pricing.test.ts`)

### Frontend Test Structure

```tsx
import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Analytics from './Analytics';

describe('Analytics settings', () => {
    it('disables save while the form is processing', async () => {
        // Arrange — minimal props matching the page interface
        render(<Analytics site={mockSite} domains={[]} />);

        // Act — user clicks save
        await userEvent.click(screen.getByRole('button', { name: /save/i }));

        // Assert — button shows processing state
        expect(screen.getByRole('button', { name: /saving/i })).toBeDisabled();
    });
});
```

### Mocking Inertia

For components using `usePage`, `useForm`, or `router`:
- Mock `@inertiajs/react` in the test file (follow patterns in existing tests)
- Pass typed props directly when testing presentational branches
- For integration-heavy flows, prefer extracting testable pure functions

### Frontend Rules

1. **Every new/edited page with logic gets a `.test.tsx`.** No exceptions beyond the narrow exemptions above.
2. **Every new/edited `lib/` or `hooks/` file gets a `.test.ts`.**
3. **Test behaviour, not implementation.** Assert what the user sees and what callbacks receive.
4. **No `any` / `as any` in tests.** Type mocks properly.
5. **Run `npm run test:unit`** before marking frontend work complete.

---

## Full-Stack (Inertia) Features

When PHP and React change together:

| Layer | Required tests |
|-------|----------------|
| Laravel controller | Feature test: status, auth, validation, `assertInertia` props |
| Form request | Validation rules and normalized input |
| React page | Render + interaction tests for props the controller sends |
| Shared types | `resources/js/types/index.ts` matches controller output (verify with `tsc`) |

The PHP feature test is the contract; the React test proves the UI handles that contract.

---

## Agent Workflow (Strict)

1. **Plan tests in pre-flight** — list backend and frontend scenarios before coding (see `.ai/rules/pre-flight.md`).
2. **Write tests with the feature** — not after, not "in a follow-up PR".
3. **Bug fixes: test first** — red → green.
4. **Run both suites** before reporting done (see `.ai/rules/verify-work.md`).
5. **Do not ask permission to write tests** — they are mandatory. Report what you covered:

> Tests added: `FooControllerTest` (happy, validation, auth), `Analytics.test.tsx` (empty state, save disabled while processing). All passing.

6. **If tests cannot be written** (e.g. missing RTL dep), install the dep and write the test — do not skip.

---

## Tests Must Survive Parallel Mode

CI runs the PHP suite with `php artisan test --parallel`, split across two runners. Each worker has its own database (`testing_test_1`, `testing_test_2`, ...) and runs only part of the suite, in no fixed order. Two rules follow:

1. **A test class that touches the database declares a database trait** (`RefreshDatabase` normally). Laravel only moves a test onto its worker database when the class uses one. Without it the test reads the empty base database and fails with "Table ... doesn't exist", even though it may pass in a serial run, where an earlier test happened to migrate.
2. **Code that waits uses `Sleep::for(...)`, never `sleep()` or `usleep()`.** The base `TestCase` fakes `Illuminate\Support\Sleep`, so a wait costs nothing in a test (check it with `Sleep::assertSlept()`). A raw `sleep()` really blocks: one polling loop once cost a test class 30 seconds per test.

The two CI runners split the suite by recorded run time from `tests/ci-timings.json`. New test files are estimated from their test count, so the file never has to be current. When the CI summary shows the two backend shards drifting apart by minutes, refresh it:

```bash
php artisan test --parallel --log-junit=junit.xml
php scripts/ci/phpunit-shard.php --record=junit.xml
```

Each CI shard also lists its 25 slowest tests on the job summary page.

---

## Commands Quick Reference

```bash
# Backend — single class
php artisan test --filter=FooControllerTest

# Backend — full suite (one worker per CPU, each with its own database)
php artisan test --parallel

# Frontend — all unit tests
npm run test:unit

# Frontend — single file (Vitest)
npx vitest run resources/js/lib/domain.test.ts

# Full gate (frontend + backend)
npm run check
```

---

## What NOT To Do

| Anti-pattern | Do this instead |
|--------------|-----------------|
| "I'll add tests in a follow-up" | Write tests in the same change |
| "Frontend test optional for small UI tweak" | Test the behaviour change |
| Skip auth test "because policy is obvious" | Always test unauthorized access |
| `migrate:fresh` to fix a test | Use `php artisan test` on `testing` DB |
| Ask "Want me to write tests?" | Write them; report coverage |
| `@ts-ignore` / `as any` in tests | Fix the types |
