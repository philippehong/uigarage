# Analysis: Review screen redo and section cut editor

Cross-check of [spec.md](spec.md), [plan.md](plan.md) and [tasks.md](tasks.md), run after tasks and again after the build (2026-12-11).

## Coverage

| Requirement | Tasks | Tests |
|---|---|---|
| FR-001 Edit cuts in review only | T009 | `CutEditorScreenTest` (shown in review, hidden when published) |
| FR-002 Lines, numbers, remove, guide | T007, T009 | `cut-editor.test.ts` (linesOf, splitAt, mergeAt); browser check on the demo site |
| FR-003 Snapping, Alt, 20 px minimum | T007 | `cut-editor.test.ts` (edge, middle, far jump, out of reach, minimum) |
| FR-004 Split and merge | T005, T006, T007 | `SectionCutServiceTest` (split, merge kept, merge deleted) |
| FR-005 Keyboard | T009 | browser check (Shift+Down moved a line 10 px) |
| FR-006 Server validation | T004 | `SectionCutServiceTest::test_a_bad_list_saves_nothing` (8 cases), other page, out of review, missing device |
| FR-007 One device, renumber | T004-T006 | `SectionCutServiceTest` (other devices untouched, slugs and positions) |
| FR-008 Keep form edits | T010 | `CutEditorScreenTest::test_saving_cuts_keeps_unsaved_form_edits_and_adds_the_new_section` |
| FR-009 Log | T011 | `SectionCutServiceTest` (move, split, merge rows) |
| FR-010 review:lessons | T012 | `SectionCutServiceTest::test_review_lessons_lists_cut_fixes` |
| FR-011 Two columns, sticky screenshot | T015 | browser check |
| FR-012 Small section cards | T016 | `ReviewScreenTest::test_section_cards_only_show_type_and_name`, `test_saving_keeps_section_styles_keywords_and_descriptions` |
| FR-013 Reject and Restore buttons | T017 | `WebsiteApprovalAndRejectionTest` (needs a reason, saves at once, restore clears, live page refused) |
| FR-014 Sticky bar, no page Reject | T018 | `ReviewScreenTest` (no reject, sticky, approve and next, next page wraps, empty queue) |
| FR-015 Keywords approved at capture | T019 | `StationResultTest` (every keyword approved, none pending) |

## Findings

1. **Fixed:** `sections` has a unique (page_id, position) index as well as (page_id, slug). Renumbering moved slugs to temporary values but not positions, so a split failed. Both now move to temporary values first.
2. **Fixed:** the guide line showed a snapped point that could not be cut (the nearest blank space is often the existing cut). The editor now falls back to the pointer, and hides the guide when neither works.
3. **Fixed:** inside a large solid area (a coloured hero) the snap jumped hundreds of px. A snap further than 24 px is ignored.
4. **Accepted:** section styles, keywords and descriptions stay in the database and on public pages. Only the review fields are gone. Removing the data is a separate decision.
5. **Accepted:** keywords are approved when the station writes them, but the station sends none today. Search over page words is spec 006 story 3.
6. **Follow-up:** the capture thread can turn the cut log into station rules (for example "merge a block with this heading into the one above"), like `skip_headings`.

No constitution conflicts. No release flag needed (admin-only tool).
