# Feature Specification: Learn from review fixes

**Feature Branch**: `feature/learn-from-review-fixes`

**Created**: 2026-12-11

**Status**: Draft

**Input**: Philippe (2026-12-11), answering the proposal "Every fix you make becomes training data": "let's do 1, 2, 3". (1) Log every fix with before, after and the page's DOM at that spot. (2) Remember per site: when a page is recaptured, reuse the editor's cuts and types for matching blocks. (3) Show the AI examples: when the AI checks a new page, add 5 to 10 of the closest past fixes to its prompt. It runs on his Claude subscription. Items 4 (weekly report and rule tuning) and 5 (train a small model) are out of scope.

## Context

Review fixes already exist in three places: `section_cut_edits` (cut moves, splits, merges, adds and removals, spec 007), `sections.ai_suggestions` (the first value before an editor changed a field) and rejected sections with a reason. `CaptureLessons` already sends two kinds of lessons to the station: corrected types per heading, and headings to skip.

What was missing: type changes and rejections were not logged as events, logged cuts had no context, a recapture threw away every fix on the page, and no AI checked section types at all (the station types with DOM rules only).

## Clarifications

### Session 2026-12-11

Philippe was away, so these use the recommended defaults. Each is easy to change.

- Q: Where are fixes logged? → A: In the existing `section_cut_edits` table, now the review fix log. New actions: `retype`, `reject`, `restore`. New columns: `website_id`, `type_before`, `type_after`, `context`.
- Q: What is "the DOM at that spot"? → A: A small snapshot from the section's DOM data, not the HTML: first 3 headings, headline, 4 button labels, landmark tag, counts, position, number of sections, page height, top and height as a share of the page, page path and type, rejection reason. A few hundred bytes per fix.
- Q: Which fixes are logged? → A: Cut changes (as before), type changes (every change, not only the first) and reject or restore. Name changes are not logged: they are taste, not a mistake.
- Q: How are blocks matched on a recapture? → A: By first heading, the same key `CaptureLessons` uses. Two blocks with the same heading map in page order. Blocks with no heading are not matched.
- Q: What is replayed? → A: Types and names an editor chose, on every matching block. Cuts only on devices where the editor changed cuts, and only when the new screenshot is within 2% (or 40 CSS px) of the height they fixed. Then matching blocks get the editor's boxes, blocks the editor removed are removed, and hand-drawn sections come back where no new block covers them.
- Q: What if a replayed box overlaps a station box? → A: The editor's box wins, the station box gives way. A box squeezed under 20 px is dropped.
- Q: Is a replayed type still "AI unsure"? → A: No. The editor already checked it, so the flag is cleared.
- Q: Which AI checks types? → A: A new AI type check after each capture, through the same command line AI as auto-fill (`UIGARAGE_AUTOFILL_DRIVER=claude-cli` or `codex-cli`), so no API money. It is off when that driver is `none`, and `UIGARAGE_TYPE_CHECK=false` turns it off alone.
- Q: What does the AI see? → A: Text facts only (the same context snapshot), the station's guess, the list of section types, and up to 8 of the editor's closest past type fixes. No screenshot.
- Q: How are the closest fixes picked? → A: A plain score, no embeddings: same starting type +3, shared words in headings, headline and buttons up to +4, same landmark +1, same place on the page (top, middle, bottom) +1. Each block gets its best match first. The newest 500 type fixes are read.
- Q: When does the AI change a type? → A: Only when it answers "sure". It never changes a type an editor chose, directly or through memory, or a rejected section. Its changes are marked `type_source = ai`, and an editor who changes one back logs a fix the next check learns from.
- Q: Is a release flag needed? → A: No. All of it runs in the admin and the capture pipeline, staff only.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Every fix is logged with context (Priority: P1)

An editor changes a section from Features grid to Testimonials, moves a cut, and rejects a promo banner. Each fix is saved with what the block looked like, so it can teach later captures even after the section is gone.

**Independent Test**: Make each fix through the services. One row per fix, with the context snapshot.

**Acceptance Scenarios**:

1. **Given** a section in review, **When** the editor saves a new type, **Then** a `retype` row holds both type slugs, the heading and the context, and the section is marked `type_source = editor`.
2. **Given** a cut moved in the cut editor, **When** it is saved, **Then** the `move` row holds the page height and the block's headings and buttons.
3. **Given** a section, **When** it is rejected then restored, **Then** one `reject` row (with the reason) and one `restore` row are logged. A restore of a visible section logs nothing.

### User Story 2 - A recapture keeps the editor's work (Priority: P1)

The editor fixed the Stripe home page. It is captured again (a retake, or a refresh later). The new sections come back with their types, names and cuts.

**Independent Test**: Write a station result, fix it, write the same result again.

**Acceptance Scenarios**:

1. **Given** a fixed page, **When** the station sends a result with the same headings, **Then** matching blocks get the editor's type (marked `memory`) and name.
2. **Given** a moved cut and a removed block on desktop, **When** the new desktop screenshot is about as tall, **Then** the editor's boxes come back and the removed block stays removed.
3. **Given** a new screenshot more than 2% taller, **When** the result is written, **Then** cuts stay as the station sent them, but types and names are still replayed.
4. **Given** a first capture, **Then** nothing changes.

### User Story 3 - The AI learns from the closest fixes (Priority: P2)

A new page is captured. The AI checks its section types with the editor's most similar past fixes as examples, and corrects the guesses it is sure about.

**Independent Test**: Fake the command line AI. Check the prompt carries the closest fix, and that only sure answers change types.

**Acceptance Scenarios**:

1. **Given** the AI driver is set, **When** the station saves a page, **Then** a type check job is queued for it. With the driver `none`, nothing is queued.
2. **Given** a past fix "What customers say about us: Features grid to Testimonials", **When** a block "What our customers say" is checked, **Then** that fix is in the prompt.
3. **Given** a sure answer with another type, **Then** the type changes, is marked `ai`, and slugs are rebuilt.
4. **Given** an unsure answer, an editor's type or a failed AI call, **Then** nothing changes.
5. `php artisan sections:check-types` runs the check on pages already in review.

### Edge Cases

- Fixes logged before spec 008 have no context: memory skips cut replay for that device (no page height).
- A type changed before spec 008 is detected by `ai_suggestions.section_type_id` and kept by memory, and skipped by the AI check.
- Deleting a page deletes its fixes (cascade), so a deleted page teaches nothing.

## Requirements *(mandatory)*

- **FR-001**: Type changes, rejections and restores MUST be logged in the fix log with context.
- **FR-002**: Every fix row MUST carry `website_id` and a context snapshot.
- **FR-003**: A station result for a page with earlier fixes MUST replay types and names on blocks with the same heading.
- **FR-004**: Cut replay MUST only happen on devices the editor fixed and when the page height changed by 2% or 40 px at most.
- **FR-005**: The AI type check MUST use the command line AI driver, never a paid API, and MUST be off when the driver is `none`.
- **FR-006**: The AI MUST NOT change a type marked `editor` or `memory`, or a hidden section.
- **FR-007**: The prompt MUST include up to 8 of the closest past type fixes.

## Success Criteria

- **SC-001**: A recaptured page whose height did not change needs no cut or type fix the editor already made.
- **SC-002**: Within a few dozen reviewed pages, the share of sections whose type the editor changes goes down (measure from the fix log: `retype` rows per page).
