<!-- rule-meta
description: Lessons learned for Laravel, PHP, Eloquent, migrations, queues. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Laravel, PHP, Eloquent, migrations, queues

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

### "Column published_at is ambiguous" when a scope is used with a join
- **Problem:** `SQLSTATE[23000]: Integrity constraint violation: 1052 Column 'published_at' in where clause is ambiguous` (SQLite: `ambiguous column name: published_at`) on the Hub query.
- **Root Cause:** `Section::scopePubliclyVisible()` used bare column names. The Hub filter counts join `pages`, which also has a `published_at` column.
- **Fix:** Qualify columns inside scopes with `$query->qualifyColumn('published_at')` (and the same for `is_hidden`) so the scope works with or without joins.
- **Files Affected:** `app/Models/Section.php`, `app/Services/PublicSite/SectionHubFilters.php`
- **Date:** 2026-12-10

### Feature tests fail with "Vite manifest not found"
- **Problem:** `Illuminate\Foundation\ViteManifestNotFoundException: Vite manifest not found at: public/build/manifest.json` in feature tests that render a page.
- **Root Cause:** The Blade root view calls `@vite`, which needs a built manifest. A fresh clone or cloud session has no `public/build`.
- **Fix:** Call `$this->withoutVite()` in tests that only check props or HTML. For a full local run, build first with `npm run build:ssr`. CI gets a manifest from `composer setup` (`npm run build`).
- **Files Affected:** `tests/Feature/PublicSite/SectionHubTest.php`, `tests/Feature/PublicSite/SectionPageTest.php`
- **Date:** 2026-12-10

### Factory `afterMaking` overwrote a value set in the test
- **Problem:** A test created a page with `submitted_at` set, but the saved row had a different `submitted_at`.
- **Root Cause:** The `PageFactory` status state sets `submitted_at` in `afterMaking`, which runs after the attributes passed to `create()`.
- **Fix:** Set the value after creation with `$page->forceFill(['submitted_at' => ...])->save()`.
- **Files Affected:** `database/factories/PageFactory.php`, `tests/Feature/Admin/ReviewScreenTest.php`
- **Date:** 2026-12-10

### Page tiles reuse the section crop script
- **Problem:** Full-page tiles needed the same master download, crop, WebP and watermark steps as section images. A second script would drift.
- **Root Cause:** The crop logic lived inside `SectionImageBuilder`.
- **Fix:** Moved the script call, master copy and upload into `MasterImageScript`. `SectionImageBuilder` and `PageImageBuilder` both use it, and the master is copied once per publish. Tiles are 3,000 CSS px bands with the watermark pattern; the card is a 4:3 crop of the top, 640 px wide.
- **Files Affected:** `app/Services/Publishing/MasterImageScript.php`, `app/Services/Publishing/PageImageBuilder.php`, `app/Services/Publishing/SectionImageBuilder.php`
- **Date:** 2026-12-10

### Renumbering sections fails on a unique index
- **Problem:** Saving a split from the cut editor failed with `UNIQUE constraint failed: sections.page_id, sections.position`.
- **Root Cause:** `sections` is unique on (page_id, position) as well as (page_id, slug). Updating rows one by one to their new position collides with a row that still holds that position.
- **Fix:** Move every row to a temporary position and slug first (`1_000_000 + id`, `renumber-{id}`), then set the real ones (`SectionCutService::renumber()`).
- **Files Affected:** `app/Services/Review/SectionCutService.php`
- **Date:** 2026-12-11

### Eloquent `except()` / `only()` return a list keyed 0, 1, 2
- **Problem:** Removing a section in the cut editor failed with "A removed section is not a section of this page on this device." although the id was right.
- **Root Cause:** `$sections->keyBy('id')->except([...])` on an Eloquent Collection matches model keys but returns the remaining models re-indexed from 0, so `->has($id)` looks up a position, not an id. The same bug made the merge code's `$removed->has($id)` check unreliable.
- **Fix:** Call `->keyBy('id')` again after `except()` / `only()` on an Eloquent Collection before using `has()` or `get($id)`.
- **Files Affected:** `app/Services/Review/SectionCutService.php`
- **Date:** 2026-12-11

### `Page::capture()` returned the old page height after a recapture
- **Problem:** PageMemory compared the editor's page height with the new screenshot and always found them equal in a test, even after the capture row was updated to a 10% taller page.
- **Root Cause:** `Page::capture($device)` reads the already loaded `captures` relation. A page loaded before the masters were saved (or a test that updated the capture row) keeps the old rows.
- **Fix:** Query fresh where the height must be current: `$page->captures()->where('device', $device->value)->first()`.
- **Files Affected:** `app/Services/Learning/PageMemory.php`
- **Date:** 2026-12-11

### Publishing a page reset a site the station was capturing
- **Problem:** Approving a page while its website was queued or capturing set the website back to "in review", so the station lost its claim.
- **Root Cause:** `PublishPageJob` always wrote the website status after publishing.
- **Fix:** It keeps a Queued or Capturing status and only moves the website on when nothing is waiting.
- **Rule:** Status writes must check what else owns the row. A job never overwrites a status set by another worker.
- **Files Affected:** `app/Jobs/PublishPageJob.php`, `tests/Feature/PublishPageJobTest.php`
- **Date:** 2026-12-11
