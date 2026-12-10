# Feature Specification: First real slice

**Feature Branch**: `feature/first-real-slice`

**Created**: 2026-12-10

**Status**: Draft (all Spec Kit steps run in one pass, see Clarifications)

**Input**: User description: "First real slice: websites, pages and sections in the database. The Mac mini station sends captures to the server API. Then the Filament review screen, and the public Hub and Section pages with real screenshots, following DESIGN.md."

Sources: PRD (https://claude.ai/artifact/6AGoBP2eEa43upcUdsQuF2), pipeline tech spec (https://claude.ai/artifact/DTyKEzBCyMdVKTx6iL8FYp), DESIGN.md, the approved page designs (https://claude.ai/artifact/DgEoMq2awYF3EBtdMbsRfw).

## Scope in one paragraph

An editor adds a website in the admin. The Mac mini station asks the server for work, captures the pages, and sends back the HD master images, the sections and their tags. The editor reviews each page in the admin, fixes tags, then approves or rejects it. Approving builds the public images and makes the page live. Visitors browse sections by type on a Hub page and open one Section page, with real watermarked screenshots. Nothing is public before an editor approves it.

Out of scope for this slice: billing and Pro (spec 002), MCP, search engine and full-text search, collections, the Website and Page public pages, merge and split of sections in review, recapture scheduling, AI cost budget, the capture script itself (it lives in the station prototype and plugs into the contract defined here).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Catalog data exists and is seeded (Priority: P1)

The library has websites, pages, captures and sections, plus the controlled lists from PRD section 5 (section types in groups, page types, industries in 2 levels, styles, color hue and tone buckets, starting keywords). Every other story writes to or reads from this.

**Why this priority**: Nothing else works without it.

**Independent Test**: Run the migrations and the taxonomy seeder on an empty database. The lists match PRD section 5 and rerunning the seeder changes nothing.

**Acceptance Scenarios**:

1. **Given** an empty database, **When** the taxonomy seeder runs, **Then** every value list from PRD section 5 exists with a stable slug, and section types and industries keep their parent group.
2. **Given** the seeder already ran, **When** it runs again, **Then** no duplicate values appear and editor renames are kept.
3. **Given** a website with a slug, **When** someone tries to create a second website with the same slug or domain, **Then** it is refused.

---

### User Story 2 - Editor queues a website (Priority: P1)

An Admin or Editor adds a website by domain in the admin. It waits as queued until a station picks it up. They can see each website's status and its pages.

**Why this priority**: The only way work enters the pipeline.

**Independent Test**: Sign in as an editor, add `linear.app`, see it listed as queued with a clean domain and slug.

**Acceptance Scenarios**:

1. **Given** a signed-in editor, **When** they add `https://www.Linear.app/`, **Then** the website is saved with domain `linear.app`, slug `linear`, name `Linear`, status queued.
2. **Given** a website already exists for a domain, **When** an editor adds the same domain again, **Then** they see a clear error and nothing is created.
3. **Given** a member (not editor or admin), **When** they open the admin, **Then** they are refused.

---

### User Story 3 - Station pulls work and sends results (Priority: P1)

The station signs in with its own token, asks for the next website, and gets one website with the pages to capture. For each page it uploads the master images (one per device), then posts the sections with their boxes, tags, colors and structured data. The page then waits in the review queue.

**Why this priority**: This is how real screenshots enter the library.

**Independent Test**: With a station token, call "next", upload a desktop master PNG, post a result with 5 sections. The page shows in review with 5 sections, and the master is stored privately.

**Acceptance Scenarios**:

1. **Given** a queued website and a valid station token, **When** the station asks for the next website, **Then** it gets that website, its status becomes capturing, and it records which station took it and when.
2. **Given** no queued website, **When** the station asks, **Then** it gets an empty answer (no work) and nothing changes.
3. **Given** two stations ask at the same moment, **When** one website is queued, **Then** only one station gets it.
4. **Given** a website taken more than 2 hours ago with no result, **When** a station asks, **Then** that website is offered again (the first station died).
5. **Given** a missing, wrong or revoked token, **When** any station call is made, **Then** it is refused with 401 and nothing changes.
6. **Given** a page result with an unknown section type, a box outside the master, or a missing master for a device it references, **When** it is posted, **Then** it is refused with 422 listing the problem and nothing is saved.
7. **Given** a valid result, **When** it is posted twice (retry after a network cut), **Then** the second post replaces the first capture's sections, never duplicates them.
8. **Given** a page the station could not capture, **When** it posts a failure with a reason from the fixed list, **Then** the page is marked failed with that step and reason and stays out of review.
9. **Given** all pages of a website are posted (in review or failed), **Then** the website status moves from capturing to in_review.

---

### User Story 4 - Editor reviews and approves a page (Priority: P1)

The editor opens a page from the review queue. They see the full desktop page with the section boxes drawn on it, with tabs for tablet and mobile. Next to it is one card per section, showing its crop, type, styles, keywords, title, description, colors. Low-confidence fields are marked and come first. The editor fixes fields, hides junk sections, then approves or rejects the page with a reason.

**Why this priority**: The constitution says nothing publishes without review.

**Independent Test**: As an editor, open a page in review, change one section type, hide one section, approve. The page goes to approved, the AI value is kept next to the edit, the hidden section never becomes public.

**Acceptance Scenarios**:

1. **Given** pages in review, **When** the editor opens the queue, **Then** pages are sorted oldest first and show the count of low-confidence fields.
2. **Given** a section with an AI type, **When** the editor changes it, **Then** the new value is saved and the original AI value is kept for accuracy stats.
3. **Given** a page in review, **When** the editor approves it, **Then** the page becomes approved, the approver and time are recorded, and publishing starts.
4. **Given** a page in review, **When** the editor rejects it, **Then** they must give a reason, the page becomes rejected and never publishes.
5. **Given** a page not in review (already published, failed), **When** someone tries to approve it, **Then** the action is not offered.
6. **Given** the first page of a new website, **When** it is reviewed, **Then** the editor can also set the website industry, styles and description.

---

### User Story 5 - Approved pages become public (Priority: P1)

After approval, the server builds the public images for each visible section from the master: a thumbnail (480 px wide) and a large image (1440 px wide), WebP, watermarked. When that works, the page and its sections are published. The clean HD master never becomes public.

**Why this priority**: Without this, approval has no visible result.

**Independent Test**: Approve a page with a real master. Each visible section gets two watermarked WebP files on the public disk, the page and sections are published, the master stays on the private disk.

**Acceptance Scenarios**:

1. **Given** an approved page, **When** publishing runs, **Then** each visible section gets its thumbnail and large image, and only then the page and its sections get a published time.
2. **Given** image building fails, **When** publishing runs out of retries, **Then** the page stays approved (not published), with the failure reason saved, and an editor can retry.
3. **Given** a published page, **Then** no public URL anywhere points at the master or a clean file.
4. **Given** publishing runs again on the same page, **Then** it overwrites the same files and does not duplicate anything.

---

### User Story 6 - Visitor browses a section type Hub (Priority: P2)

A visitor opens `/sections` or `/sections/pricing-table` and sees a grid of published sections of that type: screenshot, website name, page type. They can filter by industry, style, color and device, and page through results. Each card links to the Section page.

**Why this priority**: The first public surface, and where SEO traffic lands.

**Independent Test**: With 30 published sections of mixed types, open `/sections/hero`. Only published hero sections show, 24 per page, with working filters and correct empty state.

**Acceptance Scenarios**:

1. **Given** published and unpublished sections, **When** a visitor opens a hub, **Then** only published, visible sections show.
2. **Given** a hub with fewer than 12 results, **Then** the page is marked noindex. With 12 or more, it is indexable with a canonical URL.
3. **Given** a filter that matches nothing, **Then** the page says so in one sentence and offers "Clear filters".
4. **Given** an unknown section type slug, **Then** the visitor gets a 404.
5. **Given** a visitor with JavaScript off or a search engine, **Then** the hub HTML already contains the titles, links and image tags (server-side rendering).
6. **Given** more than 24 results, **Then** results page with links that keep the filters.

---

### User Story 7 - Visitor opens a Section page (Priority: P2)

A visitor opens `/sites/stripe/pricing/pricing-table`. They see the large watermarked screenshot, device tabs for the devices that exist, the title, description, website and page links, tags as links to hubs, and the color palette. Below are more sections of the same type.

**Why this priority**: The page people share and search engines index per section.

**Independent Test**: Open a published section URL. The page renders with all the fields above. An unpublished or hidden section returns 404.

**Acceptance Scenarios**:

1. **Given** a published section, **When** a visitor opens its URL, **Then** they see its image, title, description, tags, colors, and links to its website and its type hub.
2. **Given** a hidden section, a section of an unpublished page, or a wrong slug in any part of the URL, **Then** the visitor gets a 404.
3. **Given** a section with no mobile image, **Then** the mobile tab is not shown.
4. **Given** any section page, **Then** it has a unique title and meta description, breadcrumbs, alt text naming the section and the site, and a "watermarked preview" note.

---

### Edge Cases

- A domain is entered with protocol, `www`, path or capital letters: it is cleaned to the bare host.
- Two websites whose names make the same slug (`linear.app`, `linear.com`): the second gets `linear-2`.
- A page has two sections of the same type: slugs `features`, `features-2`.
- A master is taller than the 20,000 CSS px cap: the page is flagged truncated, not refused.
- A station posts a result for a page of a website it did not claim: refused with 409.
- A station posts a result for a page already approved or published: refused with 409, so a late retry cannot overwrite reviewed work.
- An editor changes a section's type after publishing: out of scope here. Published pages are read-only in this slice.
- A section box with zero height or outside the master bounds: refused with 422.
- Uploaded master is not a PNG, or over 200 MB: refused with 422.
- Hub filter values that do not exist: ignored, not an error.

## Requirements *(mandatory)*

### Functional Requirements

**Catalog and taxonomy**

- **FR-001**: The system MUST store websites, pages, captures (one per page and device), and sections, with the fields in Key Entities.
- **FR-002**: The system MUST store the controlled lists of PRD section 5: section types with groups, page types, industries in 2 levels, styles, color hues, color tones, keywords. Each value has a name and a unique, stable slug.
- **FR-003**: A seeder MUST load the PRD section 5 lists and be safe to run again (no duplicates, editor renames kept).
- **FR-004**: Slugs MUST be unique per scope (website slug global, page slug per website, section slug per page) and MUST NOT change once the item is published.

**Admin: websites and roles**

- **FR-005**: Admin and Editor roles MUST be able to add a website by domain. The domain MUST be cleaned (lowercase, no protocol, no `www.`, no path) and unique.
- **FR-006**: Admins MUST be able to create and revoke station tokens in the admin. A token is shown once, stored hashed.
- **FR-007**: Members MUST NOT reach the admin (already enforced by the scaffold, kept by tests).

**Station API**

- **FR-008**: Every station call MUST authenticate with a station bearer token. Revoked or unknown tokens get 401. Each call records the station's last seen time.
- **FR-009**: `next` MUST hand one queued website to one station only (atomic claim), mark it capturing with the station and time, and reclaim websites stuck in capturing for over 2 hours.
- **FR-010**: The `next` answer MUST include the website id, domain, and the pages to capture. If the website has no pages yet, it includes the home page only. Page discovery is the station's job, and new pages it finds are created when their results are posted.
- **FR-011**: The station MUST upload one master PNG per page and device. The server stores it on the private masters disk under an id-based path, with width, height, size and browser version.
- **FR-012**: The station MUST post one result per page: page URL, title, page type slug, per-device capture metadata, sections in order with box per device (CSS px), section type slug, styles, keywords, title, description, layout notes, palette, color buckets, structured data JSON, uncertain fields, and the tagger driver, model and prompt version.
- **FR-013**: The server MUST validate the whole result before saving any of it, and save it in one transaction. Unknown list values, bad boxes, or missing masters get 422.
- **FR-014**: Posting the same page result again MUST replace that page's unreviewed sections, never duplicate them.
- **FR-015**: The station MUST be able to report a failed page with a step and a reason from the fixed list in the tech spec. The page keeps them.
- **FR-016**: New keywords not in the list MUST be stored as pending suggestions on the section, not added to the public list.

**Review**

- **FR-017**: The admin MUST show a review queue of pages in review, oldest first, with their low-confidence count.
- **FR-018**: A section field is low confidence when the station listed it as uncertain, or the section type disagrees with its DOM landmark hint (for example a footer landmark not tagged Footer).
- **FR-019**: The review screen MUST show the desktop master with section boxes, device tabs, and one editable card per section (type, styles, keywords, title, description, hidden).
- **FR-020**: Every editor change to an AI value MUST keep the original AI value on the section.
- **FR-021**: Approve MUST move a page from in_review to approved, record who and when, and start publishing. Reject MUST require a reason. Neither is possible from any other status.
- **FR-022**: On the first page of a website, the editor MUST be able to set the website's industry, second industry, styles and description.

**Publishing**

- **FR-023**: Only the publish step may set published. It runs after approval, builds a 480 px thumbnail and a 1440 px large WebP per visible section from the desktop master, plus the same per other device where the section has a box there, all watermarked, on the public disk.
- **FR-024**: A page and its sections get published only after all their images exist. A failure keeps the page approved with a reason and allows a retry.
- **FR-025**: When the first page of a website is published, the website becomes published too.
- **FR-026**: Clean masters and their paths MUST never appear in public responses.

**Public pages**

- **FR-027**: `/sections` and `/sections/{type}` MUST list published visible sections, 24 per page, newest first, with filters for industry, style, color hue, and device. Unknown type slug gives 404.
- **FR-028**: `/sites/{website}/{page}/{section}` MUST show a published visible section, or 404.
- **FR-029**: Both pages MUST render on the server, with a unique title, meta description, canonical URL, breadcrumbs, and noindex when a hub has fewer than 12 results or has any filter in its query string (filtered views get clean URLs in the filter-bar spec).
- **FR-030**: Both pages MUST follow DESIGN.md: semantic tokens, pills, card radii, loading/empty/error/full states, light and dark, 320 to 1440 px.

### Key Entities

- **Website**: brand or product. Name, slug, domain, main industry, second industry, styles, description, status (queued, capturing, in_review, published, skipped), claimed by station and time, published time.
- **Page**: one URL of a website. URL, path, slug, title, page type, description, status (queued, capturing, in_review, approved, published, failed, rejected), failed step and reason, rejection reason, truncated flag, reviewed by and time, published time.
- **Capture**: one dated snapshot of a page on one device. Device, master path (private), width and height in device px, CSS width, density, file size, browser version, captured time.
- **Section**: a position on a page. Order, slug, section type, title, description, layout notes, boxes per device (CSS px), palette, structured data, uncertain fields, AI suggestions (original values), tagger driver/model/prompt version, hidden flag, landmark hint, image paths per device and size (public), published time.
- **Taxonomy values**: section type groups and types, page types, industries (parent and child), styles, color buckets (hue or tone), keywords (approved or pending).
- **Station**: a capture machine. Name, hashed token, last seen, revoked time.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: An editor can go from "add website" to a published section visible on the Hub with no manual file handling, other than the station run.
- **SC-002**: An editor can review and approve a typical page (10 sections) in under 2 minutes.
- **SC-003**: 0 public responses contain a master or clean file path (checked by tests over every public page and prop).
- **SC-004**: Hub and Section pages return server-rendered HTML that includes every section title and image tag on the page.
- **SC-005**: A station result post that fails validation leaves the database unchanged (checked by tests).
- **SC-006**: The full check (types, lint, build, Pint, PHPStan, PHPUnit and frontend tests) passes.

## Assumptions

- The station capture script (Playwright, sharp, DOM sectioning) is built in the Mac mini prototype. This slice defines the API contract and a station client command that calls it. The prototype adapts to the contract.
- Section crops for public images are made on the server from the master, with a Node script using sharp, called by Laravel Process. Node is already needed on the server for SSR.
- The watermark in this slice is a corner text mark plus a faint tiled pattern made in the image script. The final logo SVG replaces it later with no data change.
- Public files use the `public` disk locally and Cloudflare R2 in production. Masters use a private `masters` disk (local in dev, Hetzner object storage in production). Only config changes between them.
- Search (Meilisearch) comes later. Hub filters use database queries.
- Station tokens are our own hashed tokens in a `stations` table, not Sanctum, which is not installed. Passport stays for MCP.
- The tagger driver used by the station (none, claude-cli and so on) is the station's concern. The server stores what it was told.

## Clarifications

### Session 2026-12-10

Philippe asked for every Spec Kit step to run in one pass. Clarify questions were answered with the recommended option. Each one is listed for his review.

- Q: Are the public Website and Page pages part of this slice? → A: No. Hub and Section only, as the plan says. Website and Page links point to the Hub filtered by website until those pages exist.
- Q: How do masters travel from the station to the server? → A: The station uploads each master through the station API, and the server writes it to the private masters disk. No storage keys on the Mac mini. Direct-to-bucket uploads can come later if upload time hurts.
- Q: Who builds the public crops and watermark? → A: The server, at publish time, from the master (tech spec: watermark applied at publish, never on the master).
- Q: Which hub filters ship now? → A: Industry, style, color hue, device, as single choices in query strings. The full filter bar (multi-select, counts, search all filters, bottom sheet) is its own spec.
- Q: Can an editor change a published page? → A: Not in this slice. Published pages are read-only until recapture and edit flows exist.
