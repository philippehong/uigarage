<!-- rule-meta
description: Lessons learned for Filament admin. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Filament admin

> **PURPOSE:** This is a living knowledge base. Every solved bug, gotcha, or workaround in this domain gets logged here so we never re-solve the same issue. Check this file FIRST when debugging.

---

## How to Use

Before debugging, search this file for keywords from the error message or symptom.
After fixing, add a new entry using the format below.

### Entry Format

### [Short descriptive title]
- **Problem:** [Exact error message or symptom — be specific]
- **Root Cause:** [Why it happened]
- **Fix:** [What was changed]
- **Files Affected:** [File paths]
- **Date:** [YYYY-MM-DD]

---

## Entries

### Closure inside `->rules([...])` fails with "[$attribute] was unresolvable"
- **Problem:** A form field with `->rules([function (string $attribute, mixed $value, Closure $fail) { ... }])` threw `Unable to resolve dependency [Parameter #0 [ <required> string $attribute ]]` when the form validated.
- **Root Cause:** Filament evaluates every closure it finds in `rules()` through its own dependency injection, so it tries to call our validation rule closure itself instead of handing it to the validator.
- **Fix:** Wrap the rule closure in another closure that returns it: `->rules([fn (): Closure => self::domainIsFree()])`. Filament calls the outer one and passes the inner one to Laravel.
- **Files Affected:** `app/Filament/Resources/Websites/Schemas/WebsiteForm.php`
- **Date:** 2026-12-10

### Custom Blade views in a Filament panel have no Tailwind classes
- **Problem:** Utility classes in `resources/views/filament/review/*.blade.php` (master preview, section crop) rendered unstyled.
- **Root Cause:** The panel uses Filament's prebuilt CSS. We have no custom Filament theme, so our Tailwind build never scans these views and their classes are never generated.
- **Fix:** Use inline `style` attributes (and Alpine `:style` objects for dynamic values) in custom Filament views until we add a panel theme.
- **Files Affected:** `resources/views/filament/review/master-preview.blade.php`, `resources/views/filament/review/section-crop.blade.php`
- **Date:** 2026-12-10

### Header action (Approve) does nothing when the form is invalid
- **Problem:** Clicking Approve on the review screen did not approve the page and showed no error in the test. The page stayed `in_review`.
- **Root Cause:** The Approve action first calls `$this->save(shouldRedirect: false, shouldSendSavedNotification: false)` so edits are not lost. When required fields (page type, industry) are empty, `save()` halts on validation and the action stops there.
- **Fix:** Expected behaviour. Tests must fill every required field before calling Approve, and a separate test asserts `assertHasErrors(['data.page_type_id', 'data.website.industry_id'])` for the empty case.
- **Files Affected:** `app/Filament/Resources/Pages/Pages/ReviewPage.php`, `tests/Feature/Admin/ReviewScreenTest.php`
- **Date:** 2026-12-10

### Repeater items are keyed by UUID, not 0, 1, 2
- **Problem:** `fillForm(['sections.0.title' => ...])` in a Livewire test changed nothing.
- **Root Cause:** Filament repeaters key their items with generated UUIDs, so index `0` does not exist in the form state.
- **Fix:** Read the real key first: `$key = array_key_first($component->get('data.sections'))`, then fill `"sections.{$key}.title"`.
- **Files Affected:** `tests/Feature/Admin/ReviewScreenTest.php`
- **Date:** 2026-12-10

### "github.com is already in the library." when saving an existing website
- **Problem:** Editing a website and clicking Save showed `github.com is already in the library.` under the locked Domain field. Nothing saved.
- **Root Cause:** The domain field is disabled on edit, but Filament still runs its `->rules([...])`. The "domain is free" rule found the website being edited and refused it.
- **Fix:** Run the rule on create only: `->rules(fn (string $operation): array => $operation === 'create' ? [self::domainIsFree()] : [])`. Test `test_saving_an_existing_website_keeps_its_domain` covers it.
- **Rule:** A disabled field is still validated. Scope a uniqueness rule by `$operation`, or ignore the current record.
- **Files Affected:** `app/Filament/Resources/Websites/Schemas/WebsiteForm.php`, `tests/Feature/Admin/WebsiteAndStationAdminTest.php`
- **Date:** 2026-12-11
