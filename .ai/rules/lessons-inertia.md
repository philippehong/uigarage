<!-- rule-meta
description: Lessons learned for Inertia.js. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Inertia.js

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

### Vitest render crashes on Inertia `<Head>`
- **Problem:** Rendering a page component in Vitest threw because `<Head>` needs the Inertia app context, which a unit test does not create.
- **Root Cause:** `@inertiajs/react` `Head` reads the head manager from the page context set up by `createInertiaApp`.
- **Fix:** Mock the component that wraps `Head` in the test: `vi.mock('@/components/public/seo', () => ({ default: () => null }))`.
- **Files Affected:** `resources/js/pages/sections/sections.test.tsx`, `resources/js/components/public/seo.tsx`
- **Date:** 2026-12-10
