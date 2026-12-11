<!-- rule-meta
description: Lessons learned for Capture, Anthropic, OpenAI, MCP and external APIs. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Capture, Anthropic, OpenAI, MCP and external APIs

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

### Station master shows an empty frame where a product video should be
- **Problem:** GitHub's "Product walkthrough" section was captured as a blank white frame on every device. In Playwright's Chromium the `<video>` had `readyState` 0 and `error.code` 4 (`MEDIA_ERR_SRC_NOT_SUPPORTED`).
- **Root Cause:** The Chromium that Playwright downloads has no H.264 or AAC decoder (licensing), and most product videos are H.264 MP4. The video also had `preload="metadata"`, no poster and no autoplay under reduced motion, so even a playable video drew nothing until it loaded. Content that only paints while on screen was a second, separate cause of blank boxes in one-pass full-page screenshots.
- **Fix:** `launchBrowser()` starts Google Chrome (`channel: 'chrome'`) and falls back to Playwright Chromium with a log line. Masters are taken one screen at a time (`captureTiles()`), and on each screen a video with no frame yet gets `preload = 'auto'` and `load()`, with up to 3 s to reach `loadeddata`. `browser_version` now names the channel.
- **Rule:** Capture with Google Chrome, not the bundled Chromium, whenever the page may have video. When a box is blank, check the `<video>` `readyState` and `error` before changing scroll or timing code.
- **Files Affected:** `station/lib/browser.mjs`, `station/lib/tiles.mjs`, `station/capture.mjs`, `station/lib/browser.test.mjs`, `station/lib/tiles.test.mjs`
- **Date:** 2026-12-11
