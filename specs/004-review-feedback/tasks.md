# Tasks: Review and page view feedback, round 1

**Input**: [plan.md](plan.md), [spec.md](spec.md)
**Tests**: Required by constitution principle I.

## Phase 1: Foundation

- [ ] T001 Migration `add_rejection_to_sections_table`: `rejection_reason` string nullable, `rejection_note` text nullable, `rejected_by` fk users nullOnDelete, `rejected_at` timestamp nullable
- [ ] T002 [P] `app/Enums/SectionRejectionReason.php` with labels; `Section` casts and `rejectedBy()`
- [ ] T003 Visibility: `Section::scopePubliclyVisible()`, `Page::visibleSections()`, `SectionImageBuilder` skip rejected sections

## Phase 2: US1 Approve a whole website (P1)

- [ ] T004 [US1] `PageReviewService::approveWebsite()` returning approved and skipped pages
- [ ] T005 [US1] Filament action on `EditWebsite` header and `WebsitesTable` row
- [ ] T006 [US1] Tests `tests/Feature/Review/ApproveWebsiteTest.php`

## Phase 3: US2 Reject a section (P1)

- [ ] T007 [US2] Review form: rejection reason select and note per section; `saveSection()` stores reason, note, reviewer, time
- [ ] T008 [US2] `review:lessons` command writing `storage/app/review-lessons.md`
- [ ] T009 [US2] Tests: rejection saved, rejected section not public, Other needs a note, lessons report

## Phase 4: US3 Styles (P2)

- [ ] T010 [US3] Extend `TaxonomySeeder::STYLES`
- [ ] T011 [US3] Copy to AI payload and tags use website + section styles; tests

## Phase 5: US4 Images (P1)

- [ ] T012 [US4] `publish-images.mjs` `badge` flag; builders pass `pattern:false, badge:false`; config sizes
- [ ] T013 [US4] `pages:rebuild-images` rebuilds section images too
- [ ] T014 [US4] `toPng()` footer strip; Vitest

## Phase 6: US5 Page view (P1)

- [ ] T015 [US5] Outlines on hover/focus/active with transition; list hover highlights outline
- [ ] T016 [US5] Sidebar layout fix
- [ ] T017 [US5] Labeled tag groups (presenter `tagGroups`) 
- [ ] T018 [US5] Device icons
- [ ] T019 [US5] Previous/next page (presenter + `PageNav`); tests

## Phase 7: Polish

- [ ] T020 README, lessons, full checks (PHPUnit, Vitest, tsc, vp check, Pint, PHPStan, build:ssr)
