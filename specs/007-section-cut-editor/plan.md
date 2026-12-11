# Implementation Plan: Review screen redo and section cut editor

**Branch**: `feature/section-cut-editor` | **Date**: 2026-12-11 | **Spec**: [spec.md](spec.md)

## Summary

Add an edit mode to the master preview on the Filament review screen. The editor drags, adds and removes the lines between sections on the open device. The browser snaps lines to blank bands it finds in the master's pixels. "Save cuts" sends the new list of sections (top and bottom per section) to a Livewire method on `ReviewPage`, which hands it to a new `SectionCutService`. The service validates everything, rewrites the boxes, creates split sections, folds merged ones, renumbers positions and slugs, and logs each change in a new `section_cut_edits` table. `review:lessons` reads that table.

Philippe's second message widened the scope: the same PR redoes the review screen (screenshot left and sticky, small section cards with type and name, Reject section and Restore buttons, a sticky bar with Approve and next and Next page, no page-level Reject) and approves station keywords automatically. See the spec clarifications.

No recapture and no image work: the review screen already previews sections by cropping the master with CSS, and `PublishPageJob` cuts public images from the stored boxes.

## Technical Context

- **Language**: PHP 8.4 (Laravel 13), Filament 5, Livewire, Alpine (bundled with Filament), plain ES module JS.
- **Storage**: one new table, `section_cut_edits`.
- **Testing**: PHPUnit (service, Livewire review screen, lessons command), Vitest (snapping and line maths).
- **Constraints**: Filament views have no Tailwind (lesson: inline styles only). The JS ships as a Filament Alpine component, so it needs no Vite build in the panel.

## Research and decisions

- **R1. Where the JS lives.** Filament's Alpine component assets (`AlpineComponent::make()` + `x-load`) load an ES module on demand and register it as `x-data`. The file is plain JS with no imports, so Vitest can import its named helpers directly. Chosen over an inline `<script>` (does not run after Livewire morphs) and over a Vite entry (the panel does not use our Vite build). The file lives in `resources/js/filament/cut-editor.js`; `php artisan filament:assets` copies it to `public/js/app/components/` (committed, like the other Filament assets).
- **R2. Snapping in the browser.** The master is drawn into a canvas 360 px wide and one row per CSS px tall (the station's `rowProfile()` rule), then rows are marked flat when each colour channel varies by at most 10 between 4% and 96% of the width. Bands are runs of 6+ flat rows. A line within 24 CSS px of a band goes to the first row where the colour jumps by more than 24, else the band's middle. Same thresholds as `station/lib/snap.mjs`. The master is same-origin (`review.master`), so the canvas is not tainted. If the canvas fails (too tall, decode error), snapping is off and editing still works.
- **R3. What the client sends.** One ordered list per save: `{id, split_from, top, bottom}` for the open device. `id` is an existing section; a new one has `id: null` and `split_from` (the section it was cut from). Existing sections on that device that are missing from the list were merged; the server finds the kept section that covers each one's old middle. Sending the end state (not a list of operations) keeps the server simple and the save idempotent.
- **R4. Per-device edits.** Boxes are stored per device and devices differ (a mobile page stacks differently), so every change applies to the open device only. A merged-away section keeps its other device boxes and is deleted only when none is left.
- **R5. Positions and slugs.** After a save, sections are ordered by where they start on the page, as a fraction of the page height, using the first device each one has (desktop, tablet, mobile). Positions become 0..n and slugs are rebuilt with `SlugAllocator::sequence()`. Slugs are unique per page, so they are first set to a temporary value, then to the final one.
- **R6. Keeping form edits.** After saving, `ReviewPage` refills only `data.sections`: sections that still exist keep their current (possibly unsaved) form values; new ones come from `PageReviewService::formState()`.
- **R7. Logging.** One `section_cut_edits` row per changed section: `move` (box changed), `split` (new section), `merge` (box folded into the one above). It stores the heading key (`CaptureLessons::headingKey()`), so lessons can later be fed to the station like `skip_headings`.

## Data model

`section_cut_edits`

| Column | Type | Notes |
|---|---|---|
| id | bigint | |
| page_id | foreignId, cascade on delete | indexed |
| user_id | foreignId nullable, null on delete | the editor |
| section_id | unsignedBigInteger nullable | no FK: merged sections are deleted |
| device | string(16) | desktop, tablet, mobile |
| action | string(16) | move, split, merge |
| heading | string(120) nullable | normalised first heading |
| box_before | json nullable | `{y, height}`, null for split |
| box_after | json nullable | `{y, height}`, null for merge |
| created_at, updated_at | timestamps | |

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with the change | Service tests for every rule and failure, Livewire test for save and kept edits, command test for the lessons part, Vitest for the snapping and line maths. |
| II. Validate every input, scope every query | All input validated in the service (types, ranges, order, ownership through `$page->sections()`). The Livewire method is on a Filament page that already needs the Editor or Admin role. |
| III. Self-documenting code | Every new file opens with a table of contents. |
| IV. Feature branch to main | `feature/section-cut-editor`. |
| V. Local data is never disposable | One additive migration. |
| VI. Nothing publishes without review | Only pages in review can be edited; publishing is unchanged. |
| VII. One design system | Admin screen, follows the existing review views (inline styles, brand yellow for lines). |

Result: pass. No release flag: admin-only tool (permission, not a release).

## Project Structure

```text
specs/007-section-cut-editor/       spec, plan, tasks, analysis
app/Services/Review/SectionCutService.php        validate + apply + log
app/Exceptions/InvalidSectionCutsException.php   user-facing reason
app/Models/SectionCutEdit.php
database/migrations/2026_12_11_100000_create_section_cut_edits_table.php
database/factories/SectionCutEditFactory.php
app/Filament/Resources/Pages/Pages/ReviewPage.php   saveCuts() Livewire method
app/Providers/Filament/AdminPanelProvider.php or AppServiceProvider  register the Alpine component
resources/js/filament/cut-editor.js                 Alpine component + pure helpers
resources/js/filament/cut-editor.test.ts            Vitest
public/js/app/components/cut-editor.js              published copy
resources/views/filament/review/master-preview.blade.php  edit mode
app/Console/Commands/ReviewLessonsCommand.php       "Cut fixes" part
tests/Feature/Review/SectionCutServiceTest.php
tests/Feature/Admin/CutEditorScreenTest.php
tests/Feature/Console/ReviewLessonsCommandTest.php (extend)
```

## Dependencies and side effects

- Section ids change only for new and deleted sections; existing ids stay, so form state keyed by id survives.
- Slugs may change after a save. Pages in review are not public, so no public anchor breaks.
- `CaptureLessons` is unchanged; cut lessons for the station are a follow-up for the capture thread.
- After merge, run `php artisan migrate` locally.

## Complexity Tracking

None.
