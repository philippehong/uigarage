# Analysis: Learn from review fixes

Cross-check of spec, plan and tasks (speckit-analyze), 2026-12-11.

| Check | Result |
|---|---|
| Every FR has a task | FR-001 T012, FR-002 T010, FR-003 T020/T022, FR-004 T021, FR-005 T031/T033, FR-006 T031, FR-007 T030 |
| Every story has tests | US1 T014, US2 T023, US3 T034 |
| Constitution | No paid API, comments and TOC, tests for on and off states |
| Out of scope | Proposal items 4 (weekly report, rule tuning) and 5 (small model) |

Open points for Philippe (all defaults listed in spec Clarifications):

1. Heading-only matching: blocks without a heading are not remembered.
2. The AI changes a type quietly when sure; there is no "changed by AI" badge on the review screen yet.
3. Name changes are not logged as fixes.
