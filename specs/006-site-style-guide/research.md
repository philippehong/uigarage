# Research: Site style guides, fonts and text search

## R1. Which font did the browser actually use?

- **Decision**: For each text node, take the first family in the computed `font-family` that `document.fonts.check('16px "{family}"')` reports as available, else the first family, marked `uncertain`.
- **Why**: Computed style lists the whole stack. The first family can fail to load; `document.fonts.check` tells us if a face for it is ready. Exact per-glyph font is only in CDP (`CSS.getPlatformFontsForNode`), which costs one call per node; we can add it later if checks show wrong answers.
- **Alternatives**: CDP per node (accurate, slow on 200 nodes x 8 pages). Only first family (wrong when a web font fails).

## R2. Where does a font come from?

- **Decision**: Read `<link rel=stylesheet>` hrefs and `performance.getEntriesByType('resource')` font files. Map hosts: `fonts.googleapis.com`/`fonts.gstatic.com` → google; `use.typekit.net`/`p.typekit.net` → adobe; `api.fontshare.com`/`cdn.fontshare.com` → fontshare; `fonts.bunny.net` → bunny; files from the site's own host or its CDN → self_hosted; no web face → system. Google families are matched by the `family=` parameter of the CSS URL. Anything else → unknown.
- **Why**: Cross-origin stylesheets cannot be read for `@font-face src`, but their URLs and the loaded files can.
- **Note**: `source_url` for Google is `https://fonts.google.com/specimen/{Name}`; others stay null in v1.

## R3. Normalising names

- **Decision**: Strip quotes, Next.js hashed names (`__Inter_a1b2c3`, `__Inter_Fallback_…` → Inter, fallback dropped), trailing `var`/`Variable`/`VF`, weight words when they duplicate a weight (`Inter SemiBold` → Inter 600). Keep `Display`, `Text`, `Mono`, `Serif` (real separate families). Slug from the result.
- **Why**: The same font shows up under many names; filters and font pages need one.

## R4. Type scale from text nodes

- **Decision**: Group desktop text nodes by (family, size, weight). Assign roles: `display` (biggest, only if 1.25x above h1), `h1`, `h2`, `h3` from heading levels' most common style, `body` (most used size with long text), `small` (most used size below body), `button` (button leaves), `eyebrow` (uppercase or letter-spaced small text above headlines). Max 8 roles, each with size, weight, line height (ratio), letter spacing (em), case, and the specimen's node.
- **Why**: Designers think in roles, not in raw sizes. Heading levels plus use counts give stable answers across pages.

## R5. Colour roles

- **Decision**: From all sections' tokens and button leaves: `brand` = most used filled-button background that is not near white/black; `text` = top text colours (max 3); `surface` = top backgrounds (max 4); `border` = border colours (from tree when present) else none; `accent` = other saturated colours with at least 2% share. Near duplicates (ΔE < 3) merge. Each colour gets its existing bucket slug for "sites using this color".

## R6. Spacing, radius, shadows

- **Decision**: Spacing: collect gaps and padding values, find the base unit (4 or 8, whichever divides most values within 1 px), keep up to 8 steps by use. Radius: distinct values by use, `999+` shown as "pill". Shadows: top 4 strings by use.

## R7. Specimens

- **Decision**: Box of the chosen text node (relative to its section) + section desktop box → rectangle on the desktop master; crop at 2x through `MasterImageScript` (same as section images), max 1,200 px wide, AVIF. Stored under `sites/{website_id}/style-guide/{role}.avif`, rebuilt with the guide.
- **Why**: Shows the real rendering without touching font files (licensing).

## R8. Text search engine

- **Decision**: Laravel Scout, `database` engine, `Section::toSearchableArray()` returns `search_text` only, `#[SearchUsingFullText(['search_text'])]`. `shouldBeSearchable()` = published, not hidden, page and website publicly visible. Filters applied with `->query(fn ($q) => …)` reusing `BrowseFilters`.
- **Why**: No service to run, works on MySQL in production and SQLite in tests, swap to Meilisearch later by config.
- **Alternatives**: Raw `whereFullText` (no swap path), Meilisearch now (one more service on Forge and locally, not needed at our size).

## R9. Section text

- **Decision**: In-page: `innerText` of the section's parts, plus `alt` of visible images and `aria-label` of buttons without text; collapse whitespace; cap 5,000 chars. Stored in `structured_data.text`; `search_text` = headings + text (dedupe). Backfill builds `search_text` from the layout tree's text nodes and `copy`.

## R10. Exporter formats

- **Decision**: `tokens.json` follows the W3C Design Tokens format (`$value`, `$type`). `tailwind.css` is a Tailwind 4 `@theme` block (`--font-*`, `--text-*` with `--text-*--line-height`, `--color-*`, `--spacing`, `--radius-*`, `--shadow-*`). `variables.css` is `:root { … }` with the same names. `DESIGN.md` mirrors our own DESIGN.md headings (Summary, Typography, Colour, Spacing, Radius, Shadows, Buttons, How to use) so agents read it well.
