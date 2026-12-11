<!-- rule-meta
description: Lessons learned for Tailwind CSS and styling. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Tailwind CSS and styling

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

### Theme colours used only from inline styles are not emitted
- **Problem:** Colour swatches (`--color-sw-red`, etc.) were undefined in the browser, so `style={{ background: 'var(--color-sw-red)' }}` showed nothing.
- **Root Cause:** Tailwind 4 only outputs a `@theme` variable when a utility class uses it. The swatch colours are referenced by name at runtime from data, never as a class, so Tailwind dropped them.
- **Fix:** Put the swatch variables in an `@theme static { ... }` block, which always emits every variable.
- **Files Affected:** `resources/css/app.css`, `resources/js/lib/hub-url.ts`
- **Date:** 2026-12-10

### Brand font 404s in development: `url('/fonts/...')` points at Vite
- **Problem:** Locally the site showed the fallback font. The browser requested `http://localhost:5190/fonts/GeneralSans-Variable.woff2` and got 404.
- **Root Cause:** In dev, `app.css` is served by the Vite server, so an absolute `url('/fonts/...')` inside it resolves against Vite's origin. laravel-vite-plugin turns off Vite's `publicDir`, so Vite does not serve `public/fonts`. Production builds were fine.
- **Fix:** The General Sans `@font-face` rules live only in `public/fonts/general-sans.css` (already used by Filament), linked from `app.blade.php` with `asset()`. `app.css` keeps only the size-matched fallback face. A test checks the link.
- **Files Affected:** `resources/css/app.css`, `resources/views/app.blade.php`, `public/fonts/general-sans.css`, `tests/Feature/PublicSite/SectionHubTest.php`
- **Date:** 2026-12-10


### Sticky sidebar clipped its own buttons ("Co..." cut off)
- **Problem:** On the page view the sections sidebar showed half-cut "Copy to AI" buttons on the left and right, and scrolled sideways.
- **Root Cause:** A grid track (and a grid item) has `min-width: auto` by default, so it grows to fit its longest unbroken text. `truncate` on the section name never kicked in, the row got wider than the panel, and the button was pushed past the edge.
- **Fix:** The list is `grid-cols-[minmax(0,1fr)]`, rows and the `aside` get `min-w-0`, the button `shrink-0`, and the panel `overflow-x-hidden`. Rule: any grid or flex child that holds `truncate` text needs `min-w-0` (and a grid track needs `minmax(0,1fr)`).
- **Files Affected:** `resources/js/components/public/section-list.tsx`, `resources/js/pages/sites/page.tsx`
- **Date:** 2026-12-11
