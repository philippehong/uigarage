# Implementation Plan: Capture station script

**Branch**: `feature/capture-station` | **Spec**: [spec.md](spec.md)

## Summary

A Node script, `station/capture.mjs`, driven by Playwright (Chromium). `CaptureRunner` already starts it and reads its output, so no PHP change is needed. Logic that does not need a browser lives in small modules under `station/lib/` and is unit tested with Vitest.

## Technical Context

- **Runtime**: Node 24 on the station Mac (not inside Sail: the station runs on the host).
- **New dependency**: `playwright` ^1.66 (npm). Chromium is installed once with `npx playwright install chromium`.
- **Existing dependency reused**: `sharp`, to join screenshot tiles into one PNG.
- **Tests**: Vitest, `station/**/*.test.mjs` added to the include list in `vite.config.ts`.

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with change | 65 Vitest tests for the four `station/lib` modules. The browser part is verified by real runs (Stripe, GitHub). |
| II. Validate inputs | The server keeps validating every result (spec 001). The script only sends known slugs and clamped boxes. |
| III. Self-documenting code | Every file has its table of contents and section comments. |
| IV. Branch, verified before commit | `feature/capture-station`, `npm run check` and `php artisan test` green. |
| V. Local data never disposable | No migration, no reset. Local test captures are normal review queue rows. |
| VI. Nothing publishes without review | Results land `in_review`; nothing is approved by the script. |
| VII. One design system | No UI change. |

## Structure

```text
station/
├── capture.mjs           # entry: stdin -> browser -> stdout
└── lib/
    ├── urls.mjs          # clean, rank and type page URLs (+ locale prefix)
    ├── robots.mjs        # robots.txt rules
    ├── colors.mjs        # CSS colour -> hue bucket and tone
    ├── sections.mjs      # classify blocks, clamp boxes, build the result
    ├── measure.mjs       # functions run inside the page (no imports)
    └── *.test.mjs        # Vitest
```

## Key decisions

1. **Tiles, not one screenshot.** Chromium can return a blank or repeated image past about 16,000 device px. The script takes 4,000 CSS px tiles and joins them with sharp.
2. **Desktop defines the sections.** Blocks are found on desktop, each with a CSS path. Tablet and mobile measure the same paths, so one section has boxes on every device.
3. **Block finding.** Walk down single large wrappers, take the large children (at least 24 px tall and half the viewport wide), open `<main>` and very tall blocks again, then join heading-only strips to the block below.
4. **Locale prefix.** Only when the home page itself redirected to `/xx` or `/xx-yy` is that prefix ignored for ranking, so a real page like `/ai` is never mistaken for a locale.
5. **No PHP change.** The runner, API and review screen from spec 001 already handle everything the script produces.
