# Feature Specification: Font categories and a tidier style list

**Feature Branch**: `feature/style-list-cleanup` (US1), then `feature/font-categories` (US2-US4)

**Created**: 2026-12-12

**Status**: US1 merged (PR #112). US2-US4 in review.

**Input**: Philippe (2026-12-12): "I wonder if we have enough Styles to cover everything. For fonts, at some point it will be pretty hard to navigate as we will have a ton of fonts. I do like the idea of finding websites with the same font. But maybe we could also categorise those fonts (Serif, sans serif, slab, handwriting etc). That's easier to search for designers as well." He said "yes" to the proposal below, including dropping the colour-like styles.

## Context

- 43 styles in one flat list. The AI picks up to 3 per website. Five of them (Dark mode, Monochrome, Pastel, Colorful, Gradient) repeat what the Color filter says. Some are near duplicates (Clean and Minimal, Vintage and Retro, Modern / Startup / Tech). Popular trends are missing.
- Fonts are stored once per family (spec 006) and grouped by source (Google Fonts, Adobe...) in the Font filter. Nothing says whether a font is a serif or a script, so a long list will be hard to browse.

## Clarifications

### Session 2026-12-12

Decided by Philippe ("yes" to the proposal):

- Q: Change the style list? → A: Drop the 5 colour words, merge near duplicates, add 7 trends (Neo-brutalism, Claymorphism, Skeuomorphic, Maximalist, Pixel, Neon, Motion-led), group the list as Mood, Era and movement, Technique, Layout.
- Q: Font categories? → A: 6 categories (Sans serif, Serif, Slab serif, Monospace, Script and handwritten, Display), each with an optional subcategory. Filled from Google's open font tags, then the site's CSS fallback, then AI, and editors can change it.

Recommended defaults (Claude, 2026-12-12):

- Q: Where do merged styles go? → A: Clean into Minimal, Vintage into Retro, Startup into Tech. Modern is removed with no target: it fitted almost every site. Old style URLs redirect (301) to the merged style, removed ones to /pages.
- Q: Which groups? → A: Mood (Minimal, Bold, Playful, Elegant, Luxury, Friendly, Warm, Organic, Corporate, Enterprise, Tech, Futuristic, Cinematic, Maximalist), Era and movement (Retro, Y2K, Art deco, Swiss grid, Brutalist, Neo-brutalism, Scandinavian, Cyberpunk), Technique (Illustrated, Hand-drawn, Photography-led, Typographic, 3D, Glassmorphism, Neumorphism, Claymorphism, Skeuomorphic, Geometric, Grainy, Collage, Pixel, Neon, Motion-led), Layout (Editorial, Spacious, Dense, Data-heavy). 41 styles.
- Q: A style an editor adds later? → A: The admin asks for its group. Without one it shows under "Other".
- Q: Font category order of trust? → A: Editor, then Google tags, then words in the name ("Mono", "Slab", "Serif"), then the CSS fallback (`sans-serif`, `serif`, `monospace`, `cursive`, `fantasy`), then AI. A later source never overwrites an earlier, stronger one.
- Q: Does the AI run on every font? → A: Only on fonts with no category or only a CSS-fallback guess, through the same AI driver as auto-fill (server job, or the station's AI steps).
- Q: Public URLs? → A: `/fonts` lists every category with its fonts, `/fonts/category/{category}` lists one (for example `/fonts/category/serif`). A `/fonts/{font}` page shows its category and up to 8 similar fonts (same subcategory, else same category).
- Q: Font filter? → A: The Font menu groups fonts by category instead of by source.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Grouped, tidier style list (Priority: P1)

A designer opens the Style filter and sees four short groups instead of one long list, with no colour words and no near duplicates.

**Acceptance Scenarios**:

1. **Given** a site tagged Clean, **When** the migration runs, **Then** it is tagged Minimal (once) and Clean no longer exists.
2. **Given** a site tagged Dark mode, **When** the migration runs, **Then** the tag is gone.
3. **Given** the Style filter, **When** it opens, **Then** styles appear under Mood, Era and movement, Technique, Layout, A to Z inside each.
4. **Given** /styles/clean, **When** visited, **Then** it redirects to /styles/minimal.

### User Story 2 - Every font has a category (Priority: P1)

Every captured font gets a category (and a subcategory when known) without an editor having to set it.

**Acceptance Scenarios**:

1. **Given** a page set in Inter, **When** its result arrives, **Then** Inter is Sans serif / Neo grotesque from Google tags.
2. **Given** a paid font "Söhne" with the stack `Söhne, sans-serif`, **When** its result arrives, **Then** it is Sans serif from the CSS fallback.
3. **Given** a font with no category, **When** the AI step runs, **Then** it gets the AI's category, marked as an AI guess.
4. **Given** an editor set a font to Display, **When** any later capture or AI step runs, **Then** it stays Display.

### User Story 3 - Browse fonts by category (Priority: P2)

A designer opens /fonts, picks Serif, and sees every serif font used in the library with how many sites use it.

**Acceptance Scenarios**:

1. **Given** /fonts, **Then** each category shows its fonts (published sites only, no system fonts).
2. **Given** /fonts/category/serif, **Then** only serif fonts show, grouped by subcategory.
3. **Given** the Font filter on /pages, **Then** fonts are grouped by category.

### User Story 4 - Similar fonts (Priority: P3)

On a font page, a designer sees fonts in the same subcategory used in the library.

## Requirements *(mandatory)*

- **FR-001**: `styles.group` holds mood, era, technique or layout. The seeder and a migration set it.
- **FR-002**: `fonts.category`, `fonts.subcategory` and `fonts.category_source` (editor, google, name, ai, css, strongest first).
- **FR-003**: Google tags are read from a committed file (`resources/data/google-font-categories.json`), refreshed with `fonts:refresh-google-tags`. No network call during a capture.
- **FR-004**: The station sends the CSS generic fallback of each font (`fallback`). Older stations that do not send it still work.
- **FR-005**: The AI step is offered to a station only when it says it understands it, so an older station never posts a font answer to the wrong address.
- **FR-006**: `fonts:categorize` fills every font from the rules (and the AI with `--ai`).
- **FR-007**: Admin can list fonts, filter by category and source, and change a font's category (source becomes editor).
