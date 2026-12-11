# Implementation Plan: Learn from review fixes

**Branch**: `feature/learn-from-review-fixes` | **Spec**: [spec.md](spec.md)

## Summary

Turn the cut edit log into a review fix log with context, replay an editor's fixes when a page is captured again, and add an AI type check that learns from the closest past fixes. All server side, Laravel only. No station change, no new UI.

## Technical Context

Laravel 13, Filament 5, SQLite in tests, MySQL in Sail. AI through `App\Services\Autofill\CliModel` (claude-cli or codex-cli, spec 006), queued on Horizon `default`.

## Constitution Check

- Comments and table of contents on every file: yes.
- No API spend: the AI check uses the subscription command line tools only.
- Tests in both states: AI on and off, height same and changed.
- No release flag: staff-only pipeline.

## Design

| Piece | File | Role |
|---|---|---|
| Migration | `2026_12_11_500000_add_review_fix_learning_columns.php` | fix log columns, `sections.type_source` |
| Fix log | `app/Services/Learning/ReviewFixLog.php` | `record()` one row, `context()` snapshot |
| Cut fixes | `SectionCutService::log()` | now calls `ReviewFixLog`; `renumber()` public |
| Type and reject fixes | `PageReviewService::saveSection()`, `setSectionRejection()` | log `retype`, `reject`, `restore`; mark `editor` |
| Memory | `app/Services/Learning/PageMemory.php` | `remember()` before the station write, `apply()` after |
| Station write | `StationResultWriter::write()` | calls memory around the section replace |
| Examples | `app/Services/Learning/FixExamples.php` | scores past `retype` rows against new blocks |
| AI check | `app/Services/Learning/SectionTypeChecker.php` | prompt, schema, apply sure answers |
| Job | `app/Jobs/CheckSectionTypesJob.php` | queued from `PageResultController` when on |
| Command | `sections:check-types` | backfill pages in review |
| Report | `review:lessons` | counts type, reject and restore fixes |
| Config | `uigarage.type_check.enabled` (`UIGARAGE_TYPE_CHECK`) | turn the AI check off alone |

## Data

`section_cut_edits`: `+website_id` (nullable FK, cascade), `+type_before`, `+type_after` (slug strings), `+context` (json), index `(action, created_at)`.

`sections`: `+type_source` (null, `memory`, `ai`, `editor`).

## Order inside a station write

1. `PageMemory::remember()` reads old sections and fixes.
2. Old sections are deleted, new ones written (unchanged code).
3. Page fields saved.
4. `PageMemory::apply()` replays types, names and cuts, renumbers, recounts low confidence.
5. Fonts. Then, after the transaction, the AI check is queued. It skips `memory` and `editor` types.

## Risks

- Heading match misses blocks with no heading (logo clouds). Accepted for v1: those keep station types.
- Cut replay on a page whose content moved but kept its height could misplace cuts. The editor sees the page in review as always.
- The AI check adds about 20 to 60 s of subscription time per page, on the queue.
