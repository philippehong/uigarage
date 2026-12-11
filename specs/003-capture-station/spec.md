# Feature Specification: Capture station script

**Feature Branch**: `feature/capture-station`

**Created**: 2026-12-11

**Status**: Implemented (first version, heuristic tagger)

**Input**: Philippe: "Can I also see real example from real website? Like Stripe, github etc." then "let's go for the next step - push". Spec 001 built the server half of the station (API, `station:work`, `CaptureRunner`). This spec adds the missing half: the script that opens real websites, takes the screenshots and finds the sections.

## Context

`php artisan station:work` already claims a website, runs `config('uigarage.station.capture_command')` (default `node station/capture.mjs`) and sends what it prints to the server. The script did not exist, so the only content was demo data. With this spec, any website added in the admin can be captured for real on a Mac and lands in the review queue.

The contract the script must meet is fixed by spec 001: [station-capture-runner.md](../001-first-real-slice/contracts/station-capture-runner.md) (stdin and stdout) and [station-api.md](../001-first-real-slice/contracts/station-api.md) (what the server accepts).

## Clarifications

### Session 2026-12-11

Philippe asked to go ahead without more questions, so these use the recommended defaults.

- Q: Which tagger for the first version? → A: A rule-based tagger (`driver: heuristic`) that reads the page's HTML. No AI calls, no keys, no cost. Every guess is marked uncertain so review shows it. AI tagger drivers (claude-cli, anthropic-api...) stay for a later spec.
- Q: Which devices and sizes? → A: Desktop 1440, tablet 768, mobile 390 CSS px, at density 2 (retina), as the server's Device enum expects.
- Q: How long can a page be? → A: Cut at 16,000 CSS px and mark the page `is_truncated`.
- Q: Cookie banners? → A: Click "Reject" or "Only necessary" when there is such a button, otherwise hide the banner. Never click "Accept".
- Q: Which pages of a website? → A: The pages the server already knows, then links from the home page ranked by type (pricing, product, about, customers, enterprise, integrations, contact, blog, changelog, careers, security), up to `STATION_MAX_PAGES` (8).
- Q: (2026-12-11, replaces the rule above) Which pages of a website? → A: The pages the server already knows, then every page in the home page's main navigation (header and nav, menus opened by hover, never the footer), in menu order. Account and legal pages and paths deeper than two levels are skipped. A site with no usable navigation falls back to the ranked links above. `STATION_MAX_PAGES` (25) is only a safety cap.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Capture a real website (Priority: P1)

An admin adds stripe.com in the admin. The station runs `station:work`. A few minutes later, the review queue holds Stripe's home, pricing, product, about, customers and other pages, each with desktop, tablet and mobile masters and its sections outlined.

**Independent Test**: Add github.com, run `php artisan station:work --once` with a station token: the review queue shows up to 8 GitHub pages in review, each with 3 masters and at least 3 sections.

**Acceptance Scenarios**:

1. **Given** a queued website, **When** the station runs, **Then** the script prints one result per page and exits 0, even if some pages failed.
2. **Given** a page, **When** it is captured, **Then** its masters are PNGs exactly `css_width x height` CSS px at density 2, and every section box fits inside its master.
3. **Given** a site that redirects to a country version (stripe.com to stripe.com/au), **When** links are ranked, **Then** `/au/pricing` counts as a pricing page and `/au` is not captured twice.

### User Story 2 - Fail clearly (Priority: P1)

When a page cannot be captured, the review queue shows why, with the step and reason enums from spec 001.

**Acceptance Scenarios**:

1. **Given** robots.txt disallows a path for every crawler, **Then** the page fails with `discover / robots_disallowed` and is not opened.
2. **Given** an HTTP 401, 403, 429 or 503, or a bot check page ("Just a moment"), **Then** the page fails with `capture / blocked`.
3. **Given** a redirect to a login path, **Then** `capture / login_required`. Given an error page or a page with almost no text, **Then** `capture / blank_page`. Given a load longer than 45 s, **Then** `capture / timeout`.
4. **Given** no section can be found, **Then** `segment / segment_failed`.

### User Story 3 - Useful first guesses (Priority: P2)

Each section arrives with a section type, a title (its first heading), colour buckets and the headings and button labels as structured data, so the editor corrects guesses instead of typing everything.

**Acceptance Scenarios**:

1. **Given** a `<header>` at the top and a `<footer>`, **Then** they are `navbar` and `footer`, and not marked uncertain.
2. **Given** the first block after the navbar, **Then** it is `hero`.
3. **Given** a heading-only strip above a block, **Then** it is joined to that block instead of becoming its own section.

### Edge Cases

- A page longer than 16,000 CSS px: cut, `is_truncated: true`, sections below the cut dropped.
- A tablet or mobile capture fails while desktop worked: the page is still sent, with only the masters that worked.
- An element found on desktop is hidden on mobile: that section has no mobile box.
- More than 60 blocks: only the first 60 are sent (API limit).

## Requirements *(mandatory)*

- **FR-001**: The script MUST follow the runner contract: JSON on stdin, one JSON object on stdout, logs on stderr only, exit 0 when the run finished.
- **FR-002**: The script MUST check robots.txt (the `uigarage` group if any, else `*`) before opening a page.
- **FR-003**: The script MUST NOT accept cookies or tracking, and MUST NOT use stealth tricks to get past bot checks. A blocked page fails with `blocked`.
- **FR-004**: Every value sent MUST pass the server validation in `PageResultRequest` (known slugs only, boxes inside masters, at most 60 sections).
- **FR-005**: The tagger MUST report `driver: heuristic`, `prompt_version: h1`, and list every guessed field in `uncertain_fields`.
- **FR-006**: Pure logic (URL ranking, robots rules, colour buckets, section building) MUST live in `station/lib/*.mjs` with Vitest tests.

## Success Criteria

- **SC-001**: Stripe and GitHub each produce at least 6 pages in review from one `station:work` run. Verified 2026-12-11: Stripe 8, GitHub 8.
- **SC-002**: A page takes under 2 minutes for all three devices on an Apple silicon Mac. Measured: about 35 to 50 s.

## Out of Scope

- AI tagging (descriptions, styles, keywords). Later spec.
- Object storage for masters (still local disk, see the MinIO lesson).
- Scheduling `station:work` on the Mac mini (launchd). Covered in quickstart only.
