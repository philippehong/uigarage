# Feature Specification: Page-first browsing and Copy to AI

**Feature Branch**: `feature/page-first-browsing`

**Created**: 2026-12-10

**Status**: Draft

**Input**: User description: "Page-first browsing and Copy to AI. Make websites and pages the main entry of UI Garage instead of isolated section crops. Home and a browse list show pages, filterable by industry, style, page type and color using the existing top filter bar pattern. The page view shows the full-page screenshot with each section outlined and labeled; a list of sections jumps to each one. Each section has a Copy to AI button that copies the section image plus its JSON so it can be pasted into an AI tool; fallback downloads when clipboard images are not supported. Section search and section pages are removed; only websites and pages have URLs. Watermark rules from spec 001 still apply. Out of scope: capture pipeline changes, MCP, billing."

## Context

Philippe tried spec 001 locally (2026-12-10) and found the section-first navigation confusing: visitors land on cropped sections with no page around them. A section only makes sense next to the page it came from. Spec 002 makes the page the main thing people browse, and turns each section into something you take away from the page (Copy to AI).

## Clarifications

### Session 2026-12-10

Philippe was away, so these were answered with the recommended defaults. Each one is easy to change before the plan is built.

- Q: What URL does the browse list use, and which filter gets a clean URL? → A: `/pages` lists all pages. Page type gets a clean URL (`/pages/{page-type}`, for example `/pages/pricing`). Other filters and combinations use query strings and are noindex.
- Q: Does the website URL get its own page in this spec? → A: Yes. `/sites/{website}` shows the website's details and its published pages as cards. Unpublished websites return 404.
- Q: What does a page card image show? → A: The top of the desktop capture, cropped to 4:3, watermarked.
- Q: In which image format is the section copied to the clipboard? → A: PNG, made in the browser from the public watermarked image, because PNG is the one image type every current browser can copy.
- Q: What anchor identifies a section on its page? → A: The section slug, which is already unique within its page (for example `#pricing-table`).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Browse real pages (Priority: P1)

A visitor opens UI Garage and sees a grid of captured pages from real websites. Each card shows the top of the page, the website name and the page type (Home, Pricing...). They narrow the list with the top filter bar (industry, style, page type, color) and open a page.

**Why this priority**: This replaces the confusing section hub. Without it there is no way in.

**Independent Test**: With 3 published pages and 1 in review, the browse list shows exactly the 3 published pages, filters narrow it, and each card opens its page.

**Acceptance Scenarios**:

1. **Given** published pages exist, **When** a visitor opens the home page, **Then** they see page cards (newest first) and a link to browse all pages at `/pages`.
2. **Given** the browse list, **When** the visitor picks industry "Fintech", **Then** only pages of Fintech websites (including child industries) remain, and the URL reflects the filter (`/pages?industry=fintech`).
5. **Given** the page type filter alone, **When** the visitor picks "Pricing", **Then** the URL is `/pages/pricing` and the list is indexable.
3. **Given** a page that is in review, rejected or hidden, **When** anyone browses, **Then** it never appears.
4. **Given** filters that match nothing, **When** the list loads, **Then** an empty state offers to clear the filters.

---

### User Story 1b - See a website's pages (Priority: P2)

A visitor opens a website (from a card or a page view) at `/sites/{website}` and sees its name, domain, industry and its published pages as cards.

**Independent Test**: A website with 2 published pages and 1 in review shows exactly the 2 published cards; an unpublished website returns 404.

---

### User Story 2 - See a page with its sections (Priority: P1)

On a page, the visitor sees the whole captured page from top to bottom. Each section is outlined and labeled with its type. A section list (sticky on desktop, a sheet on mobile) jumps to any section. Desktop, tablet and mobile captures switch with tabs when more than one exists.

**Why this priority**: This is the context the section crops were missing.

**Independent Test**: A published page with 7 sections shows the full screenshot, 7 outlines in the right places, and clicking a section in the list scrolls to it.

**Acceptance Scenarios**:

1. **Given** a published page, **When** a visitor opens `/sites/{website}/{page}`, **Then** they see the full page image with every visible section outlined and labeled, plus website and page details (industry, page type, styles, colors).
2. **Given** the section list, **When** the visitor clicks "Pricing table", **Then** the view scrolls to that section and highlights it.
3. **Given** a hidden section, **When** the page renders, **Then** it is not outlined, listed or copyable.
4. **Given** a very tall page, **When** it loads, **Then** the first screen shows quickly and the rest loads as the visitor scrolls.

---

### User Story 3 - Copy a section to AI (Priority: P1)

Next to each section (in the list and on hover over its outline) there is a "Copy to AI" button. One click puts the section image and a short JSON description of the section on the clipboard, ready to paste into Claude, ChatGPT or another tool. Where the browser cannot copy an image, the button downloads the image and the JSON instead and says so.

**Why this priority**: This is how a page turns into something a builder can use.

**Independent Test**: Clicking Copy to AI on a section puts an image and the section JSON on the clipboard (or downloads both), and shows a confirmation.

**Acceptance Scenarios**:

1. **Given** a section, **When** a visitor clicks Copy to AI, **Then** the clipboard holds the section image (PNG) and its JSON, and a toast says "Copied image and details".
2. **Given** a browser that blocks image copy, **When** they click Copy to AI, **Then** the image and a `.json` file download, and a toast explains why.
3. **Given** a visitor or free account, **When** they copy, **Then** the image is the watermarked one. The JSON never contains private storage paths.
4. **Given** the JSON, **When** pasted, **Then** it includes website, page URL, section type, title, description, layout notes, palette, styles, keywords, the page URL with the section anchor, and the structured data captured for it (when present).

---

### User Story 4 - Section pages and section search are removed (Priority: P2)

Only websites and pages have public URLs. The section hub (`/sections`, `/sections/{type}`) and the standalone section page (`/sites/{website}/{page}/{section}`) are removed. A section can still be linked to with an anchor on its page (`/sites/{website}/{page}#{section-slug}`), which opens the page view scrolled to and highlighting it. The site has not launched, so no redirects are needed.

**Why this priority**: Philippe's decision (2026-12-10): one clear way in, no cropped sections without context.

**Independent Test**: `/sections`, `/sections/pricing-table` and `/sites/acme/home/hero` all return 404; `/sites/acme/home#hero` opens the page focused on the hero; no navigation links to a section URL.

**Acceptance Scenarios**:

1. **Given** the old section hub or section URLs, **When** requested, **Then** they return 404.
2. **Given** a page URL with a section anchor, **When** opened, **Then** the page view scrolls to and highlights that section.
3. **Given** the sitemap and page HTML, **When** generated, **Then** they list websites and pages only.

### Edge Cases

- A page with no visible sections: the page still shows, with "No sections marked on this page".
- A page captured on desktop only: no device tabs.
- Overlapping or touching section boxes: outlines stay readable, labels do not cover each other.
- A section near the bottom of a very tall page: jumping to it loads the needed part of the image first.
- Clipboard permission denied: fall back to download, never fail silently.
- Copying on mobile Safari: image copy may be limited; download fallback applies.
- Slow network: page cards and the page image show skeletons, never layout jumps.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The home page MUST show the newest published pages as cards (top-of-page image, website name, page type) and link to the browse list.
- **FR-002**: The browse list at `/pages` MUST list only published pages of published websites, 24 per page, newest first. `/pages/{page-type}` MUST show the same list filtered by that page type.
- **FR-003**: The browse list MUST offer filters for industry (a parent includes its children), style, page type and color, using the existing filter bar behavior (counts, zero-count values hidden, active filters as removable pills).
- **FR-004**: Unfiltered browse pages with enough results MUST be indexable; filtered or thin lists MUST be noindex, following the spec 001 SEO rules.
- **FR-004b**: `/sites/{website}` MUST show a published website's details and its published pages as cards, and return 404 for unpublished or unknown websites.
- **FR-005**: The page view MUST show the full captured page for the selected device, split into image tiles so it loads progressively.
- **FR-006**: The page view MUST outline and label every visible section at its captured position, for each device it has a box for.
- **FR-007**: The page view MUST list the page's visible sections in order; choosing one MUST scroll to it and highlight it.
- **FR-008**: Each visible section MUST have a Copy to AI action that copies the section image (as PNG) and its JSON to the clipboard in one action.
- **FR-009**: When the browser cannot copy an image, Copy to AI MUST download the image and a JSON file instead and tell the user.
- **FR-010**: The Copy to AI JSON MUST follow one documented, versioned shape and MUST NOT include private storage paths, master files or internal IDs beyond the public slugs.
- **FR-011**: Visitors and free accounts MUST get watermarked images everywhere in this feature (page tiles, section images, copied images). Clean images are out of scope until Pro exists.
- **FR-012**: The section hub and standalone section pages MUST be removed. Their URLs MUST return 404. Only websites and pages have public URLs.
- **FR-013**: A page URL with a section anchor MUST open the page view scrolled to and highlighting that section. Page URLs for unpublished pages MUST return 404.
- **FR-014**: Public navigation, page HTML and the sitemap MUST link to websites and pages only.
- **FR-015**: Publishing a page MUST produce the watermarked page tiles and a card image (top of the desktop capture, 4:3), alongside the section images it already produces, without any change to the review flow.
- **FR-016**: The demo data command MUST keep producing pages that exercise this feature (published pages with tiles and sections).

### Key Entities

- **Website** (existing): gains a public page at `/sites/{website}`.
- **Page** (existing): gains public page tiles per device and a card image, both watermarked.
- **Section** (existing): keeps its box per device, images and tags. It has no public URL of its own; it is reached by an anchor on its page, named by its slug.
- **Section copy payload**: the JSON a visitor copies. Versioned, public data only.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A first-time visitor reaches a full page with outlined sections in 2 clicks or fewer from the home page.
- **SC-002**: Copy to AI puts both image and details on the clipboard, or downloads both, on current Chrome, Safari and Firefox desktop, in under 2 seconds.
- **SC-003**: The first screen of a page view shows within 2 seconds on a normal connection, even for pages over 15,000 px tall.
- **SC-004**: 100% of section anchors on a page open that section highlighted, and no public link points at a section URL.
- **SC-005**: No public response ever includes a master path or a clean (unwatermarked) image.

## Assumptions

- Decided by Philippe (2026-12-10): section pages and section search are removed fully. SEO comes from website and page URLs. The site has not launched, so removed URLs need no redirects.
- The section JSON uses what capture already stores (description, layout notes, palette, structured data, tags). Richer DOM data arrives with the real capture script, with no change to the payload shape (fields are optional).
- Pages show desktop first; tablet and mobile tabs appear when those captures exist.
- Copy to AI is free for everyone in v1. Pro later swaps in clean images with no change to the button.
- Real captures (Stripe, GitHub) come from the capture script, a separate piece of work. This spec is tested with demo data.
