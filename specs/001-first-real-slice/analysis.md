# Analysis: spec, plan and tasks consistency (2026-12-10)

Run of `/speckit-analyze`. Read-only report.

| ID | Category | Severity | Finding | Resolution |
|---|---|---|---|---|
| A1 | Coverage | Low | SC-002 (review a page in under 2 minutes) has no automated test. | Accepted. Measured by hand in the 50-site test. |
| A2 | Coverage | Medium | FR-022 (website fields on first page) was only implied in T041. | T041 names it explicitly. |
| A3 | Consistency | Medium | Spec said "noindex with more than one filter", PRD says filtered combos use query strings and are noindex. | Spec FR-029 fixed: any query-string filter is noindex. |
| A4 | Ambiguity | Low | "Capturing" timeout of 2 hours could cut a slow 8-page website. | Kept. 8 pages x 3 devices x 45 s is about 18 minutes. Config value. |
| A5 | Constitution | None | Principle VI: only `PublishPageJob` sets `published_at`. Station endpoints refuse approved, published and rejected pages. | Tested in T037 and T053. |
| A6 | Coverage | Low | Edge case "master over 200 MB" covered by the Form Request max rule. | T037 covers non-PNG; size uses the same rule. |
| A7 | Dependency | Medium | The station capture script is outside this repo. | Contract in `contracts/station-capture-runner.md`. The prototype adapts to it. |

Every functional requirement maps to at least one task. No unmapped tasks. No critical issues, so implementation can start.
