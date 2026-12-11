# Tasks: Review screen redo and section cut editor

**Input**: [plan.md](plan.md), [spec.md](spec.md)

**Tests**: Required by constitution principle I. Every behaviour task names its test.

One PR, branch `feature/section-cut-editor`.

## Phase 1: Setup

- [x] T001 Read `.ai/rules/lessons-filament.md`, `lessons-laravel.md`, `PageReviewService`, `master-preview.blade.php`, `station/lib/snap.mjs` (no file change)

## Phase 2: Foundational

- [x] T002 Migration `create_section_cut_edits_table`, model `SectionCutEdit`, factory, `Page::cutEdits()`
- [x] T003 `app/Exceptions/InvalidSectionCutsException.php`

## Phase 3: User Stories 1-3 - Move, split, merge (P1)

**Independent test**: saving a list of sections through the service changes only the open device's boxes, creates and deletes the right sections, and renumbers them.

- [x] T004 [US1] `SectionCutService::apply(Page, Device, list, ?User)`: validation (status, capture, ids, order, overlap, bounds, min height, merged inside a kept one) and moves; test `tests/Feature/Review/SectionCutServiceTest.php` (move, each failure saves nothing, other devices untouched)
- [x] T005 [US2] Splits in the service: new section with the source's type, `low_confidence_fields` = section_type, no tags; positions and slugs in page order; tests in the same file
- [x] T006 [US3] Merges in the service: lower box folded into the upper, deleted when no box left, kept with other devices otherwise; tests in the same file
- [x] T007 [P] [US1] `resources/js/filament/cut-editor.js`: pure helpers `rowProfile`, `findBands`, `snapLine`, `segmentsFrom`, `moveLine`, `splitAt`, `mergeAt` + the Alpine component; test `resources/js/filament/cut-editor.test.ts`
- [x] T008 [US1] Register the Alpine component (`AlpineComponent::make('cut-editor', ...)`), run `filament:assets`, commit the published file
- [x] T009 [US1] Edit mode in `master-preview.blade.php`: Edit cuts, lines, handles, remove buttons, guide line, Save and Cancel, keyboard; only for pages in review
- [x] T010 [US1] `ReviewPage::saveCuts(string $device, array $sections)`: calls the service, refills sections keeping form edits, notifications; test `tests/Feature/Admin/CutEditorScreenTest.php` (saves, keeps unsaved tag edits, refuses outside review, shows edit button only in review)

## Phase 4: User Story 4 - Lessons (P2)

- [x] T011 [US4] Service logs move, split and merge rows with heading and boxes; test in `SectionCutServiceTest`
- [x] T012 [US4] `review:lessons` "Cut fixes" part (totals, newest 200 lines); test in `tests/Feature/Console/ReviewLessonsCommandTest.php`

## Phase 4b: User Stories 5-7 - Faster review screen (added after Philippe's second message)

- [x] T015 [US5] `PageReviewForm`: two columns, sticky screenshot left (3/5), fields right (2/5); browser check
- [x] T016 [US5] Section cards: crop, type, custom name only; `saveSection()` leaves fields the form does not send untouched; tests in `ReviewScreenTest`
- [x] T017 [US6] `rejectSectionAction` / `restoreSectionAction` + `PageReviewService::rejectSection()` / `restoreSection()`; tests in `WebsiteApprovalAndRejectionTest`
- [x] T018 [US5] Sticky bar in `ReviewPage`: Approve and next, Save, Next page; `PageReviewService::nextInReview()`; page-level Reject removed; tests in `ReviewScreenTest`
- [x] T019 [US7] `StationResultWriter` approves every keyword; tests in `StationResultTest`

## Phase 5: Polish

- [x] T013 Update `PageReviewForm` sections comment (cut lines exist now), `CLAUDE.md` unchanged
- [x] T014 Run Pint, PHPStan, PHPUnit, Vitest, tsc, vp check; log any new gotcha in `.ai/rules/lessons-*.md`

## Dependencies

T002-T003 before T004. T004-T006 before T010. T007 before T008-T009. T011 with T004-T006. T012 after T011.
