# Implementation Plan: Site style guides, fonts and text search

**Branch**: one branch per user story from `main`, after the search dialog PR (spec 005) merges | **Date**: 2026-12-11 | **Spec**: [spec.md](spec.md)

## Summary

Turn the design data capture already stores into five things designers use. The station adds two small reads (fonts with their source, and each section's visible text). The server stores fonts once, builds one versioned style guide JSON per website after each publish, and indexes section text with Laravel Scout's database driver. One formatter (`StyleGuideExporter`) writes DESIGN.md, Tailwind 4, CSS variables and tokens JSON for both the guide and the per-section style card. Everything sits behind the staff-only `style-guides` release flag, and the paid parts behind one `pro` check.

Build order = story order. Each story is one PR, merged before the next starts (Philippe's "one task at a time").

| PR | Story | Ships |
|---|---|---|
| 1 | Foundation + US1 | flag, `isPro()`, fonts tables, station font read, `fonts:backfill`, style guide builder, page, downloads |
| 2 | US6 | Page meta: station reads meta and OG tags, uploads the OG image, Social preview card, review screen |
| 3 | US2 | Font filter on `/pages` and `/sites`, Fonts group in the search dialog |
| 4 | US3 | Section text from the station, Scout index, `sections:index-text`, spec 005's `q` placeholder swapped for the index |
| 5 | US4 | Style card on the page view |
| 6 | US5 | `/fonts/{font}`, links from the guide |

## Technical Context

**Language/Version**: PHP 8.3+ (Laravel 13), TypeScript 5 (React 19), Node 22 (station and image script)

**Primary Dependencies**: New: `laravel/scout` (database driver, no external service). Existing: Pennant (flag), sharp via `resources/node/publish-images.mjs` (specimen crops), Playwright (station), Lucide icons.

**Storage**: New page columns `meta_description`, `og_title`, `og_description`, `og_image` (stored path). New tables `fonts`, `font_page`, `website_style_guides`. New column `sections.search_text` (text, MySQL full-text index). Specimen images on the public disk under `sites/{website_id}/style-guide/`.

**Testing**: PHPUnit (builder maths on fixture sections, routes, flag on/off, Pro vs visitor, 403 downloads, visibility rules, Scout search, commands), Vitest (station font and text readers as pure functions, guide page, style card, exporters' output parses with `postcss`).

**Target Platform**: Laravel app on Forge/Hetzner; station on Philippe's Mac.

**Project Type**: Web application (Laravel monolith, Inertia React, Filament) + Node station script.

**Performance Goals**: Guide page first screen under 2 s (guide JSON read from one row, specimens lazy). Text search under 300 ms at 50,000 sections. Guide build under 10 s per website in a queued job.

**Constraints**: No font files fetched or served. No master or storage paths in public props. Station API stays backward compatible. No paid AI.

**Scale/Scope**: 10,000 websites, 50,000 pages, about 400,000 sections.

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with the change | Each task names its test. Builder rules are pure PHP classes tested on fixture JSON. Station readers are pure functions tested in Vitest. |
| II. Validate every input, scope every query | Station fields validated in `PageResultRequest` (types, caps). Public queries start from publicly visible pages and drop hidden sections. Downloads check `pro` on the server. |
| III. Self-documenting code | Every new file opens with a table of contents. |
| IV. Feature branch to main | `feature/style-guide`, `feature/font-filter`, `feature/text-search`, `feature/section-style-card`, `feature/font-pages`. |
| V. Local data is never disposable | Additive migrations only. Backfill commands fill old rows, no wipe. |
| VI. Nothing publishes without review | Guides and search only read published data. `PublishPageJob` stays the only publisher and dispatches the guide rebuild after it. |
| VII. One design system | Guide page, card and font page use DESIGN.md tokens, pills, card radii, one primary action per view. |

Result: pass. Note on the flag rule: the flag hides the unreleased feature; Pro is an entitlement, not a flag. Both are used, each for its own job.

## Project Structure

### Documentation

```text
specs/006-site-style-guide/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── public-routes.md
│   ├── station-api.md
│   └── style-guide-json.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code

```text
station/lib/fonts.mjs                     # new: in-page font read (families, roles, weights, hosts)
station/lib/fonts-source.mjs              # new: pure: host/name -> source, name normalising
station/lib/text.mjs                      # new: in-page visible text per section (US3)
station/lib/sections.mjs                  # adds structured_data.text
station/lib/meta.mjs                      # new: meta + OG tags (US6)
station/capture.mjs                       # calls the readers, posts page fonts and meta, uploads the OG image

app/Features/StyleGuides.php              # release flag, staff only
app/Http/Middleware/EnsurePro.php         # `pro` middleware
app/Models/{Font,WebsiteStyleGuide}.php   # new; User::isPro(), Page::fonts(), Website::styleGuide()
app/Support/Fonts/FontName.php            # normalise "Inter var", "__Inter_a1b2" -> "Inter"
app/Services/StyleGuides/
├── StyleGuideBuilder.php                 # sections -> guide JSON (orchestrates the parts below)
├── TypeScale.php                         # text nodes -> up to 8 roles
├── ColorRoles.php                        # tokens -> brand/text/surface/border/accent
├── SpacingScale.php                      # gaps/paddings -> base unit + steps
├── ButtonStyles.php                      # button leaves -> filled/outline
├── StyleSummary.php                      # template sentences from the guide
├── SpecimenCutter.php                    # crops via MasterImageScript
└── StyleGuideExporter.php                # DESIGN.md, tailwind.css, variables.css, tokens.json
app/Jobs/BuildStyleGuideJob.php           # unique per website, queue `publish`
app/Console/Commands/{FontsBackfill,StyleGuidesRebuild,SectionsIndexText}Command.php
app/Http/Controllers/PublicSite/{StyleGuideController,StyleGuideDownloadController,FontController}.php
app/Services/PublicSite/SectionTextSearch.php # Scout query behind spec 005's `q` (US3)
app/Services/PublicSite/BrowseFilters.php # + font filter

resources/js/pages/sites/style-guide.tsx
resources/js/pages/fonts/show.tsx
resources/js/components/public/global-search/*  # spec 005's dialog: Fonts group, Words group (US2, US3)
resources/js/components/public/style-guide/*.tsx
resources/js/components/public/section-style-card.tsx
resources/js/components/public/pro-lock.tsx   # blurred preview + one Get Pro button
```

**Structure Decision**: Same monolith. Builder rules split into small single-purpose classes so each is testable on fixture JSON. One exporter serves both guide and style card, so the output formats live in one place.

## Dependencies and side effects

- Waits on spec 005 (search dialog) for US2's dialog group and all of US3's UI. US1 does not touch the dialog, but still waits, to keep one build in flight.
- Station change: Philippe must pull `main` on his MacBook before new captures carry fonts and text. Old captures are filled by the backfill commands (fonts without source).
- `BuildStyleGuideJob` runs after `PublishPageJob` and after hide/unpublish in `PageReviewService`.
- Scout adds `config/scout.php` and `SCOUT_DRIVER=database` to `.env.example`. MySQL full-text index needs a migration; SQLite tests skip the index (LIKE fallback).
- After deploy: `php artisan migrate`, `fonts:backfill`, `style-guides:rebuild`, `sections:index-text`.

## Complexity Tracking

No violations.
