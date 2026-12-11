# Feature Specification: Review and page view feedback, round 1

**Feature Branch**: `feature/review-feedback-round-1`
**Created**: 2026-12-11
**Status**: Draft
**Input**: Philippe's feedback after reviewing the first real Stripe and GitHub captures (2026-12-11).

## Summary

Make review faster (approve a whole website, reject one section with a reason that becomes a lesson), let a website carry many styles from a longer list, stop covering screenshots with watermarks, and polish the page view: outlines on hover only, an always-usable section sidebar, labeled tags, device icons, and previous/next page navigation.

## Clarifications

### Session 2026-12-11

Defaults chosen while Philippe was away. Each can change in review.

- Q: Who can approve a whole website, and what happens to pages that are not ready? → A: Editors and admins. One action on the website approves every page in review. A page with no page type, or a website with no industry, is skipped and listed in the result.
- Q: What does rejecting a section do? → A: The section is hidden from the public site and keeps a reason (one of a fixed list) plus an optional note. "Other" needs a note. The page itself can still be approved.
- Q: How do rejections become lessons? → A: `php artisan review:lessons` writes a report grouped by reason, plus section type corrections. Claude reads it and turns repeat patterns into lessons in `.ai/rules/lessons-apis.md` and fixes in the capture script.
- Q: Where does the watermark go? → A: Images shown on the site have no tiled pattern and no corner badge. Copy to AI and downloads add a footer strip under the image: "UI Garage · uigarage.com" and the source page.
- Q: How do styles work? → A: A website can have any number of styles, and they apply to every page and section of the site (tags, filters, Copy to AI JSON). A section may add up to 3 of its own. The list grows from 19 to about 40 styles.
- Q: Previous and next page order? → A: The same order as the website page list. No wrap at the ends.

## User Scenarios & Testing

### User Story 1 - Approve a whole website (Priority: P1)

An editor opens a website in the admin and approves every page in review at once.

**Acceptance Scenarios**:

1. **Given** a website with 8 pages in review, all with a page type, and an industry set, **When** the editor runs "Approve all pages", **Then** 8 pages become approved and each is queued for publishing.
2. **Given** one of those pages has no page type, **Then** 7 are approved and the result names the skipped page and why.
3. **Given** the website has no industry, **Then** no page is approved and the editor is told to set the industry first.

### User Story 2 - Reject a section with a reason (Priority: P1)

An editor rejects one bad section (a wrong cut, a cookie banner, a broken screenshot) and picks why.

**Acceptance Scenarios**:

1. **Given** a page in review, **When** the editor rejects a section with reason "Wrong cut", **Then** the section keeps the reason, who rejected it and when, and it is never public.
2. **Given** reason "Other" and no note, **Then** saving fails with a message asking for a note.
3. **Given** rejected sections exist, **When** `php artisan review:lessons` runs, **Then** it writes a markdown report with counts per reason, examples (website, page, section type, size, note) and section type corrections.

### User Story 3 - Styles for the whole website (Priority: P2)

1. **Given** a website with styles Modern, Tech and Retro, **Then** every page view shows all three under "Style", each page appears in the page list for each of those style filters, and every section's Copy to AI JSON lists them.
2. **Given** the taxonomy seeder runs on an existing database, **Then** the new styles are added and nothing existing is removed.

### User Story 4 - Clean screenshots, marked downloads (Priority: P1)

1. **Given** a published page, **When** images are rebuilt, **Then** page tiles, cards and section images have no tiled pattern and no corner badge.
2. **When** a visitor uses Copy to AI or the download fallback, **Then** the PNG has a footer strip with "UI Garage · uigarage.com" and the source page under the screenshot.
3. The clean HD master still never reaches visitors (public images stay 1x WebP).

### User Story 5 - Page view polish (Priority: P1)

1. Section outlines and their labels are invisible until the pointer is over the section, its row in the sidebar is hovered, or it is the anchored section. They fade in and out in about 150 ms. Keyboard focus also shows them.
2. On desktop, the sidebar shows every row's title and Copy to AI button with nothing cut off, and stays in view while scrolling.
3. Tags are grouped with a label each: Page type, Industry, Style, Colors.
4. Device tabs show an icon for Desktop, Tablet and Mobile next to the name.
5. Previous and next arrows show the title of the neighbouring page of the same website and link to it. The first page has no previous, the last no next.

### Edge Cases

- A website with one published page shows no previous/next.
- Rejecting every section leaves the page approvable; it then shows "No sections marked on this page."
- Un-rejecting a section (clearing the reason) makes it visible again unless it is hidden.

## Requirements

- **FR-001**: The admin MUST offer "Approve all pages" on a website (edit page header and table row) for editors and admins, with a confirmation that shows the count.
- **FR-002**: Approve-all MUST reuse the single page approval rules and skip pages that fail them, listing each skip.
- **FR-003**: Each section in review MUST offer a rejection reason from: Wrong cut, Two sections in one, Split in two, Not a section (popup, banner, empty), Broken screenshot, Duplicate, Wrong section type, Other. Plus an optional note (required for Other).
- **FR-004**: A rejected section MUST never be public, and MUST store reason, note, reviewer and time.
- **FR-005**: `review:lessons` MUST write `storage/app/review-lessons.md` and print its path.
- **FR-006**: Website styles MUST be unlimited and MUST apply to tags, filters and Copy to AI JSON for every page of the site.
- **FR-007**: The style list MUST grow to about 40 entries, added by the taxonomy seeder without removing any.
- **FR-008**: Public images MUST have no pattern and no corner badge. `pages:rebuild-images` MUST rebuild section images too.
- **FR-009**: Copied and downloaded section PNGs MUST carry a footer strip with the brand and source page.
- **FR-010**: The page view MUST implement User Story 5.

## Success Criteria

- **SC-001**: Approving a 16-page website takes one action instead of 16.
- **SC-002**: Every rejected section has a reason; the lessons report groups 100% of them.
- **SC-003**: No public image contains the watermark text.
- **SC-004**: On a 1280 px wide window, every sidebar row shows its full Copy to AI button.

## Assumptions

- Pro and MCP clean downloads are later work; this round only changes the free, public images.
- A visitor can still save the on-screen image without a footer. Philippe accepted that by asking for the change.
