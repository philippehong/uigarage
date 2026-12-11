# Feature Specification: Site style guides, fonts and text search

**Feature Branch**: `feature/site-style-guide` (spec), then one branch per user story

**Created**: 2026-12-11

**Status**: Draft

**Input**: Philippe (2026-12-11): "I also want to capture the OG image, title and description of each page." And: "Let's do the page style guide first and leave the Figma for later. But I do want all the rest you mentioned." The rest: capture font family names and where each font comes from, add a Font filter, capture page text for keyword search, a style card per section with one-click copy as CSS variables or Tailwind, and "sites using this font or color". He called the style guide "like having a DESIGN.md file per site" and "a paid feature for sure". Copy to Figma is out of scope.

## Context

Capture already reads a lot of design data from the DOM, with no AI. Since PR #34, every section's `structured_data` holds a layout tree (text, fonts, sizes, weights, line height, letter spacing, colours, radius, padding, gaps, shadows, buttons) and `tokens` (the most used values per group). Today this data is only used by Copy to AI. This spec turns it into things designers can use:

1. A style guide per website, shown as a page and downloadable as DESIGN.md, Tailwind or CSS variables (Pro).
2. Fonts as a first-class category: real family names, where each font comes from, a Font filter.
3. Text search over the words on every page, for the new global search dialog.
4. A style card per section, with one-click copy.
5. "Sites using this font" and "Sites using this color" lists.

The global search dialog (spec 005, another thread) is being built now. Text search and the Font filter plug into it, so no code starts before that PR merges.

## Clarifications

### Session 2026-12-11

Philippe was away, so these use the recommended defaults. Each one is easy to change before the plan is built.

- Q: How is "Pro" checked when billing does not exist yet? → A: A single `pro` entitlement check (`User::isPro()` and a `pro` middleware). Until billing ships it answers yes for Admins and Editors only. The billing spec later adds "has an active subscription". The whole feature also sits behind a staff-only release flag (`style-guides`) until Philippe launches it.
- Q: What do visitors and free accounts see on a style guide? → A: The summary, the font names (with their source) and the main colours. The type scale, spacing, radius, shadows, buttons and all downloads are Pro. Locked parts show a blurred preview with one "Get Pro" button, so the page still ranks and shows what Pro gives.
- Q: Which pages feed a website's style guide? → A: Every published page of the website, desktop data only. Hidden sections are left out. The guide rebuilds each time a page of the website is published or unpublished.
- Q: How are fonts shown when we cannot serve the site's own font files? → A: Specimens are cut from the screenshot: the real headline or body text, as rendered on the site. We never download or serve a site's font files.
- Q: What powers text search? → A: Laravel Scout with the `database` driver. On MySQL it uses a full-text index; in tests (SQLite) it falls back to LIKE. No new service to run. Meilisearch can replace it later without changing callers.
- Q: Are the style card's copy buttons Pro? → A: Yes. Everyone sees the card's values. "Copy as CSS variables" and "Copy as Tailwind" are Pro. Copy to AI stays as it is.
- Q: Does "Sites using this color" match exact hex codes? → A: No. It uses the existing colour buckets (hue and tone), so a slightly different purple still matches. Exact hex is shown on the guide.
- Q: Is the AI style summary in scope? → A: No paid AI. The summary is written from the data with templates (like the TLDR descriptions). An AI-written "voice" summary can come later through the station's subscription drivers.
- Q: Is the OG image stored or linked? → A: Stored. The server keeps a resized AVIF copy, because sites change or delete OG images. (Build change 2026-12-11: the station sends the address and the server downloads it, so old pages can be backfilled the same way.)
- Q: Is the social preview Pro? → A: No, free for everyone. It is page context, like the screenshot.
- Q: Is the style guide served over MCP? → A: Not in this spec. MCP is not built yet. The guide's JSON is versioned so the MCP spec can serve it as is.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Read a website's style guide (Priority: P1)

A designer opens a website on UI Garage, for example Stripe, and clicks "Style guide". They see one page that reads like the site's own design system: a short summary, the fonts and where they come from, the type scale with real specimens, the colour palette by role, spacing, radius, shadows and buttons. A Pro member downloads it as DESIGN.md (for an AI agent), a Tailwind 4 theme or CSS variables.

**Why this priority**: Philippe named it the most useful feature and the paid hook. It also needs the font data the other stories use.

**Independent Test**: A website with 3 published pages has a style guide at `/sites/{website}/style-guide`. Its fonts, type scale and colours match the values stored on those pages' sections. A Pro user can download all 4 files; a visitor sees the free parts and a blurred preview.

**Acceptance Scenarios**:

1. **Given** a published website with published pages, **When** a visitor opens `/sites/{website}/style-guide`, **Then** they see the summary, the fonts with their source (Google Fonts, Adobe Fonts, Fontshare, self-hosted, system) and the main colours, and the other parts are blurred behind one "Get Pro" button.
2. **Given** a Pro user, **When** they open the same page, **Then** they see the full guide: type scale (role, size, weight, line height, letter spacing, case, specimen), colours by role (brand, text, surface, border, accent) with hex and how often each is used, spacing scale, radius, shadows and button styles.
3. **Given** a Pro user, **When** they click Download, **Then** they can get `DESIGN.md`, `tailwind.css` (Tailwind 4 `@theme`), `variables.css` and `tokens.json`, each built from the same data.
4. **Given** a visitor, **When** they request any download URL directly, **Then** they get 403 and no file.
5. **Given** a page of the website is published or unpublished, **When** the job finishes, **Then** the style guide is rebuilt from the current published pages.
6. **Given** a website with no published pages, **When** anyone opens its style guide URL, **Then** they get 404.
7. **Given** the website page and the page view, **When** they render, **Then** they link to the style guide.

---

### User Story 2 - Fonts as a filter (Priority: P2)

Capture records the real font families a page uses, which role each plays (headings, body, buttons, code), which weights are used and where each font comes from. Browsing and the global search dialog get a Font filter with its own icon.

**Why this priority**: Designers often look for "sites that use Inter" or a specific foundry. It is almost free, and the style guide already needs the data.

**Independent Test**: After capturing a page that uses Inter (Google Fonts) and a self-hosted display font, the page has 2 fonts with the right roles, weights and sources, and `/pages?font=inter` lists it.

**Acceptance Scenarios**:

1. **Given** a capture, **When** the station reports results, **Then** each page carries its fonts: family, role, weights, source and the host the files came from.
2. **Given** existing pages captured before this feature, **When** `fonts:backfill` runs, **Then** families and roles are filled from the stored section data, with source "unknown" until the page is captured again.
3. **Given** the browse lists (`/pages`, `/sites`), **When** a visitor picks a font, **Then** only pages or sites using it remain, and the filter shows counts like the other filters.
4. **Given** the global search dialog, **When** the visitor types "inter", **Then** a Fonts group lists matching fonts with the Type icon, and choosing one adds a Font pill.
5. **Given** a generic or system family (`system-ui`, `-apple-system`, Arial, Helvetica, sans-serif), **When** it is stored, **Then** it is marked as a system font and kept out of the filter unless it is the only font of the page.

---

### User Story 3 - Search the words on pages (Priority: P3)

A designer types a word, for example "pricing calculator" or "trusted by", and finds the screenshots that say it. Results are sections, shown with their page and opened at the section anchor.

**Why this priority**: The search dialog has a "Words in screenshots" row waiting for it. The text is already in the DOM, so it costs nothing.

**Independent Test**: With a published section whose text contains "Start your free trial", searching "free trial" returns it; a hidden section or unpublished page with the same text is not returned.

**Acceptance Scenarios**:

1. **Given** a capture, **When** the station reports results, **Then** each section carries its visible text (headings, paragraphs, buttons, labels, image alt text), capped per section.
2. **Given** existing sections, **When** `sections:index-text` runs, **Then** their search text is built from the stored layout tree and copy, with no recapture.
3. **Given** the search dialog, **When** the visitor types at least 2 characters, **Then** the "Words in screenshots" group shows up to 5 matching pages with a snippet of the matching section, and "Show N screenshots" opens the full list.
4. **Given** a result, **When** chosen, **Then** it opens `/sites/{website}/{page}#{section}` at the first matching section.
5. **Given** hidden sections, unpublished pages or unpublished websites, **When** anyone searches, **Then** they never appear.
6. **Given** a search with filters (industry, page type, font...), **When** run, **Then** results respect them.

---

### User Story 4 - Style card per section (Priority: P4)

On the page view, each section has a "Style" button next to "Copy to AI". It opens a card with that section's fonts, sizes, colours, spacing, radius and shadows, shown visually. Pro members copy it as CSS variables or a Tailwind 4 theme in one click.

**Why this priority**: The quickest way to take one section's look. It reuses the style guide's formatter.

**Independent Test**: A section with stored tokens shows a card whose values match its `structured_data.tokens`; a Pro user copies CSS that parses and contains those values; a visitor sees the values and a "Get Pro" button instead of the copy buttons.

**Acceptance Scenarios**:

1. **Given** a section with design data, **When** anyone clicks Style, **Then** a card shows its fonts (family, size, weight), colours (swatches with hex), spacing, radius and shadows.
2. **Given** a Pro user, **When** they click "Copy as CSS variables" or "Copy as Tailwind", **Then** the clipboard holds valid CSS and a toast confirms.
3. **Given** a visitor or free account, **When** they open the card, **Then** the copy buttons are replaced by one "Get Pro" button.
4. **Given** a section without design data, **When** the page renders, **Then** the Style button is not shown.

---

### User Story 5 - Sites using this font or color (Priority: P5)

From a style guide, a font name or a colour links to every site using it. Each font gets a public page at `/fonts/{font}` listing the sites that use it, with its source and a link to the foundry or Google Fonts page.

**Why this priority**: Easy once fonts are indexed, and good for SEO ("websites using Inter").

**Independent Test**: With 3 published websites using Inter, `/fonts/inter` lists exactly those 3; clicking a colour in a guide opens `/sites?color={bucket}`.

**Acceptance Scenarios**:

1. **Given** a font used by published websites, **When** anyone opens `/fonts/{font}`, **Then** they see its name, source, a specimen cut from one of the sites, and the sites using it (newest first, 24 per page).
2. **Given** a font used only by unpublished websites, or a system font, **When** its URL is requested, **Then** it returns 404.
3. **Given** a style guide, **When** the visitor clicks a font name, **Then** they go to its font page; **When** they click a colour, **Then** they go to the sites list filtered by that colour bucket.
4. **Given** a font page with fewer than 3 sites, **When** it renders, **Then** it is noindex (thin content).

### User Story 6 - Page meta and social preview (Priority: P2)

Capture records each page's meta title, meta description, Open Graph title, description and image (plus the Twitter card image when there is no OG image). The page view shows a "Social preview" card: the OG image with its title and description, as a link would look when shared.

**Why this priority**: Philippe asked for it (2026-12-11). OG images are designed assets designers like to study, and the meta text also feeds search. It is a small, separate PR, built right after the style guide.

**Independent Test**: After capturing a page with an OG image, the page stores the 5 meta values and a copy of the image; the page view shows the social preview; a page without OG tags shows no card.

**Acceptance Scenarios**:

1. **Given** a capture, **When** the station reports results, **Then** each page carries `meta_title`, `meta_description`, `og_title`, `og_description` and the OG image (`og:image`, else `twitter:image`), with relative URLs made absolute.
2. **Given** an OG image, **When** the station captures the page, **Then** it downloads the image (max 5 MB, image types only) and uploads it with the result. The server stores a resized copy (max 1,200 px wide, AVIF) so the card works even if the site changes its image.
3. **Given** the page view, **When** the page has an OG image or OG text, **Then** a "Social preview" card shows them. **When** it has neither, **Then** no card.
4. **Given** the review screen in Filament, **When** an editor reviews a page, **Then** the meta values and OG image are shown read-only.
5. **Given** text search (US3), **When** it indexes a page, **Then** the meta title and description are searchable too.
6. **Given** pages captured before this feature, **When** nothing is recaptured, **Then** they simply have no meta (no backfill possible without a capture).

### Edge Cases

- A site loads a font that no text uses (icon fonts, unused weights): only families that render visible text are recorded. Icon fonts (Font Awesome, Material Icons, names with "icon") are ignored.
- A font stack falls back (the web font failed to load): the stored family is the one the browser actually used where it can tell, else the first family in the stack, marked uncertain.
- Variable fonts: weights are the values actually used, not the font's range.
- Two sites name the same font differently ("Inter", "Inter var", "InterVariable", "__Inter_a1b2c3" from Next.js): names are normalised to one font (suffixes like "var", "Variable", "Display" kept only when they are a real separate family, hashes removed).
- A website with one page and one section: the guide still renders, with fewer rows, never empty headings.
- Very large text (a long legal page): search text is capped per section and per page.
- Text in images is not searched (no OCR).
- Dark mode captures: the guide uses light captures in this spec. Dark palette is a later addition.
- A colour used once (a one-off illustration) does not become a palette role. Roles need a minimum share.

## Requirements *(mandatory)*

### Functional Requirements

**Capture (station)**

- **FR-001**: The station MUST report, per page, the font families that render visible text, with their role (heading, body, button, code), weights used, source (google, adobe, fontshare, bunny, self_hosted, system, unknown) and the host the font files came from.
- **FR-002**: The station MUST report, per section, its visible text (headings, paragraphs, list items, buttons, labels, image alt text), whitespace-collapsed and capped at 5,000 characters per section.
- **FR-003**: The station MUST NOT download, store or upload any font file.
- **FR-004**: The station API MUST accept the new fields as optional, so an older station keeps working.

**Fonts**

- **FR-005**: The server MUST store fonts once (normalised name, slug, source, system flag) and link them to pages with role, weights and use count.
- **FR-006**: `fonts:backfill` MUST fill fonts for pages captured before this feature from their stored section data, without a recapture.
- **FR-007**: `/pages` and `/sites` MUST offer a Font filter that behaves like the other filters (counts, zero hidden, removable pill, clean URL rules from spec 002).
- **FR-008**: The global search dialog MUST list matching fonts in a Fonts group with the Lucide `Type` icon and add a Font pill when one is picked.

**Style guide**

- **FR-009**: Each published website with at least one published page MUST have a style guide built from its published pages' desktop section data, stored as versioned JSON.
- **FR-010**: The guide MUST contain: summary, fonts (with role, source, weights), type scale (up to 8 roles), colours by role (brand, text, surface, border, accent) with hex and share, spacing scale, radius scale, shadows and button styles (filled and outline).
- **FR-011**: The guide MUST rebuild when a page of the website is published, unpublished or hidden, and `style-guides:rebuild {--website=}` MUST rebuild on demand.
- **FR-012**: Specimens MUST be cut from the desktop master capture at the text node's box (2x, so they stay sharp), stored as public images, and never rendered from the site's font files.
- **FR-013**: The guide page MUST show the summary, fonts and main colours to everyone, and the rest only to Pro users. Non-Pro users see a blurred preview and one "Get Pro" button.
- **FR-014**: Pro users MUST be able to download `DESIGN.md`, `tailwind.css`, `variables.css` and `tokens.json`. Download routes MUST answer 403 for everyone else.
- **FR-015**: The website page and page view MUST link to the style guide.

**Text search**

- **FR-016**: Each visible, published section MUST be searchable by its text. Hidden sections, unpublished pages and unpublished websites MUST never appear in results.
- **FR-017**: `sections:index-text` MUST build search text for existing sections from their stored data.
- **FR-018**: Text search MUST replace spec 005's placeholder `q` match (LIKE over titles and copy) behind the same endpoints, so the dialog and `/pages?q=` need no new routes. Results stay page cards, each with a snippet and a link to its first matching section.
- **FR-019**: Text search MUST accept the same filters as browsing (industry, page type, style, color, font, device).

**Style card**

- **FR-020**: Each section with design data MUST have a Style action on the page view that shows its tokens visually.
- **FR-021**: Pro users MUST be able to copy the section's tokens as CSS variables or a Tailwind 4 `@theme` block. Others see a "Get Pro" button instead.

**Sites using**

- **FR-022**: Each non-system font used by at least one published website MUST have a public page at `/fonts/{font}` listing those websites. Others MUST return 404.
- **FR-023**: Font pages with fewer than 3 websites MUST be noindex.
- **FR-024**: Font names and colours in a style guide MUST link to the font page and to the sites list filtered by colour bucket.

**Page meta**

- **FR-028**: The station MUST report per page: meta title, meta description, OG title, OG description and OG image URL (fallback `twitter:image`), each optional, text capped at 500 characters.
- **FR-029**: The station MUST download the OG image (max 5 MB, `image/*` only, 10 s timeout) and upload it with the result; the server MUST store a resized AVIF copy and never hotlink the site's image.
- **FR-030**: The page view MUST show a Social preview card when OG image or text exists, free for everyone, and the review screen MUST show the same values read-only.

**Release and access**

- **FR-025**: Every route of this feature MUST sit behind the `style-guides` release flag (staff only until launch) and answer 404 when it is off. Search dialog groups and filters MUST hide when it is off.
- **FR-026**: The Pro check MUST live in one place (`User::isPro()`, `pro` middleware) so billing can extend it later.
- **FR-027**: No public response MUST expose master paths, storage paths or font file URLs.

### Key Entities

- **Font**: one font family, normalised. Name, slug, source, source URL (Google Fonts or foundry page when known), system flag.
- **Page font**: a font used on a page. Role, weights, use count, host the files came from.
- **Style guide**: one per website. Versioned JSON built from its published pages, when it was built, how many pages and sections fed it.
- **Specimen**: an image cut from the published page image showing a real text sample for a type role or font.
- **Page meta**: meta title, meta description, OG title, OG description and the stored OG image, on the page. The meta title reuses the existing `original_title`.
- **Section search text**: the visible words of a section, indexed for search.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: For the 16 captured Stripe and GitHub pages, the style guide lists the fonts a designer would name by eye (checked by Philippe), with the right source.
- **SC-002**: A style guide page shows its first screen in under 2 seconds on a normal connection.
- **SC-003**: The downloaded `tailwind.css` and `variables.css` parse without errors, and `DESIGN.md` reads correctly when pasted into Claude (checked once by hand).
- **SC-004**: A text search returns its first results in under 300 ms server time with 50,000 sections.
- **SC-005**: Searching any heading text of a published section finds that section in the top 5 results.
- **SC-006**: No font file, master path or storage path appears in any public response (checked by test).
- **SC-007**: Capture time per page grows by less than 10%.

## Assumptions

- Search dialog (spec 005) ships first. It already has a simple `q` (LIKE over titles and copy), `/search/suggest` groups and filter types in `BrowseFilters`. This spec extends those, with no new search routes.
- Real captures happen on Philippe's MacBook (`station/capture.mjs`). The cloud container cannot reach most live sites, so real-site checks happen there.
- Billing is not built. Until it is, "Pro" means Admin or Editor.
- Font source is detected from stylesheet and font file hosts. A self-hosted copy of a Google font counts as self-hosted.
- The station's existing layout tree keeps its current shape; this spec only adds keys.

## Out of Scope

- Copy to Figma (Figma plugin, clipboard format or Figma MCP).
- Serving style guides over MCP (the JSON is ready for it).
- OCR of text inside images.
- Dark-mode palettes in the guide.
- Paid AI summaries.
- Billing and checkout. "Get Pro" links to `/pricing` once billing ships; until then it says "Pro is coming soon".
