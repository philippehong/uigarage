<!-- rule-meta
description: Lessons learned for General and cross-cutting. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: General and cross-cutting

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

_No entries yet._

### `git rm` of the last file in a folder deletes the folder
- **Problem:** Writing a new test into `tests/Feature/PublicSite/` failed with "No such file or directory" right after the old tests there were removed.
- **Root Cause:** git does not track folders. Removing the last tracked file also removes the empty folder from disk.
- **Fix:** `mkdir -p` the folder before writing the new file.
- **Files Affected:** `tests/Feature/PublicSite/*`
- **Date:** 2026-12-10

### "No links to /sections" test matched image paths
- **Problem:** A test asserting the page HTML has no `/sections` link failed although no link existed.
- **Root Cause:** Factory image paths look like `storage/sections/...`, which also contain `/sections`.
- **Fix:** Assert on the real URL forms only: `url('/sections')`, its JSON-escaped form, and `href="/sections"`.
- **Files Affected:** `tests/Feature/PublicSite/HomeAndWebsiteTest.php`
- **Date:** 2026-12-10

### A retake nearly replaced an editor's hand cuts
- **Problem:** Framer's home page was queued for a retake minutes after the editor made 9 cut edits on it. It was undone before the station ran.
- **Root Cause:** The hand-edit count was printed but did not stop the retake.
- **Fix:** The page was put back in review. Pages with `section_cut_edits` are now left out of bulk retakes.
- **Rule:** Before any retake, count `SectionCutEdit` rows per page and skip pages that have them unless the editor says so. A check must block, not just print.
- **Files Affected:** none (process)
- **Date:** 2026-12-12

### A PR merged into the wrong branch
- **Problem:** PR #76 merged into `claude/project-thread-77xjaz`, not main.
- **Root Cause:** The repo's default branch had been changed, and `gh pr create` targets the default branch.
- **Fix:** Re-opened the change against main (PR #77). The default is main again.
- **Rule:** Always pass `--base main` to `gh pr create`, and check `baseRefName` after merging.
- **Files Affected:** none (process)
- **Date:** 2026-12-11
