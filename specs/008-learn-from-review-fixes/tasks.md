# Tasks: Learn from review fixes

## Phase 1: Setup

- [x] T001 Migration: fix log columns and `sections.type_source`
- [x] T002 `SectionCutEdit` actions `retype`, `reject`, `restore`, `CUT_ACTIONS`; `Section::TYPE_FROM_*`

## Phase 2: US1 Log every fix (P1)

- [x] T010 `ReviewFixLog::record()` and `context()`
- [x] T011 `SectionCutService::log()` uses it
- [x] T012 `PageReviewService` logs type changes and reject or restore, marks `editor`
- [x] T013 `review:lessons` counts the new fixes, cut list keeps cut actions only
- [x] T014 Tests: `tests/Feature/Learning/ReviewFixLogTest.php`

## Phase 3: US2 Remember per page (P1)

- [x] T020 `PageMemory::remember()` and `apply()` (types, names, cuts, removals, hand-drawn sections)
- [x] T021 `PageMemory::fitBoxes()` and `sameHeight()`
- [x] T022 `StationResultWriter::write()` calls it
- [x] T023 Tests: `tests/Feature/Learning/PageMemoryTest.php`

## Phase 4: US3 AI with examples (P2)

- [x] T030 `FixExamples::closest()` and `score()`
- [x] T031 `SectionTypeChecker` with `CliModel`, schema, sure-only apply
- [x] T032 `CheckSectionTypesJob`, queued from `PageResultController`
- [x] T033 `sections:check-types` command, `uigarage.type_check.enabled`
- [x] T034 Tests: `tests/Feature/Learning/SectionTypeCheckerTest.php`

## Phase 5: Polish

- [x] T040 Lesson: `Page::capture()` reads the loaded relation
- [x] T041 Pint, PHPStan, full suite
