# Tasks: Capture station script

**Input**: [plan.md](plan.md), [spec.md](spec.md)

**Tests**: Required by constitution principle I.

## Phase 1: Setup

- [X] T001 Add `playwright` ^1.66 to `package.json`, install Chromium for the station (`npx playwright install chromium`)
- [X] T002 Add `station/**/*.test.mjs` to the Vitest include list in `vite.config.ts`

## Phase 2: Pure helpers (tested)

- [X] T003 [P] `station/lib/urls.mjs`: `cleanPageUrl`, `pickPagesToCapture`, `pageTypeFromPath`, `localePrefix`; tests in `urls.test.mjs`
- [X] T004 [P] `station/lib/robots.mjs`: `parseRobots`, `isAllowed` (wildcards, end anchor, longest match); tests in `robots.test.mjs`
- [X] T005 [P] `station/lib/colors.mjs`: `parseCssColor`, `hueBucket`, `toneOf`; tests in `colors.test.mjs`
- [X] T006 `station/lib/sections.mjs`: `classifyBlock`, `clampBox`, `mergeIntroBlocks`, `buildSections`; tests in `sections.test.mjs`

## Phase 3: User Story 1 - Capture a real website (P1)

- [X] T007 `station/lib/measure.mjs`: freeze CSS, `dismissOverlays`, `hideFloatingLayers`, `findBlocks`, `measurePaths`, `collectLinks`
- [X] T008 `station/capture.mjs`: read stdin, robots, discovery, per device open/scroll/screenshot tiles, build result, print JSON
- [X] T009 Real run: Stripe and GitHub through `station:work --once` into the local review queue

## Phase 4: User Story 2 - Fail clearly (P1)

- [X] T010 Map robots, HTTP status, bot check titles, login redirects, blank pages, timeouts and empty segmentation to `CaptureStep` / `FailureReason` values in `capture.mjs`
- [X] T011 Real run: an unreachable domain (`initech.test`) fails with `capture / timeout`

## Phase 5: Polish

- [X] T012 `quickstart.md`: run the station on a Mac
- [X] T013 `npm run check` and `php artisan test` green
