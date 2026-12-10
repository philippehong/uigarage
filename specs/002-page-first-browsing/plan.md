# Implementation Plan: Page-first browsing and Copy to AI

**Branch**: `feature/page-first-browsing` | **Date**: 2026-12-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/002-page-first-browsing/spec.md`

## Summary

Replace the section hub and section pages with page-first browsing. Publishing also cuts watermarked page tiles and a 4:3 card image from the master, using the existing image script (tiles and the card are just more crops). New public routes: home with the newest page cards, `/pages` and `/pages/{page-type}` with the filter bar, `/sites/{website}` and `/sites/{website}/{page}`. The page view stacks the tiles, draws section outlines from the stored boxes, lists sections, and offers Copy to AI (PNG image + versioned JSON, download fallback). The old section routes, controllers, presenters and React pages are deleted.

## Technical Context

**Language/Version**: PHP 8.3+ (Laravel 13), TypeScript 5 (React 19), Node 22 for the image script

**Primary Dependencies**: Inertia 3 (SSR), sharp via `resources/node/publish-images.mjs` (unchanged contract), Clipboard API in the browser. No new packages.

**Storage**: One new nullable JSON column `pages.images` (tiles and card per device). Files on the existing public disk under `sites/{website_id}/pages/{page_id}/`.

**Testing**: PHPUnit feature tests (routes, visibility, props, 404s, publish output, no master paths), Vitest for the page view, outline maths and the copy payload/fallback.

**Target Platform**: Linux server for the app; current Chrome, Safari, Firefox desktop for Copy to AI.

**Project Type**: Web application (Laravel monolith, Inertia React, Filament).

**Performance Goals**: Page view first screen under 2 s; tiles lazy-load below the fold. `/pages` under 300 ms server time at 10,000 pages (indexed, 24 per page).

**Constraints**: Clean images and master paths never reach public responses. The review flow does not change. Tiles stay under the WebP 16,383 px limit.

**Scale/Scope**: 10,000 websites, 50,000 pages. Pages up to 40,000 CSS px tall.

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with the change | Every task pairs code with PHPUnit or Vitest tests, including 404 tests for removed routes and a no-master-path scan of all new public props. |
| II. Validate every input, scope every query | Public pages are read-only GETs. Every query starts from `published` pages of `published` websites and drops hidden sections. Filter values are looked up by slug; unknown values are ignored. |
| III. Self-documenting code | New files open with a table of contents and section comments. |
| IV. Feature branch to main | `feature/page-first-browsing`, PR into `main`. |
| V. Local data is never disposable | One additive migration. A command rebuilds images for already published pages, no wipe needed. |
| VI. Nothing publishes without review | `PublishPageJob` stays the only publisher. It now also builds tiles and the card before setting `published_at`. |
| VII. One design system | Pages reuse the public layout, filter bar, tokens, pills and card radii. All four data states covered. |

Result: pass, no violations. Re-checked after Phase 1 design: still pass.

## Project Structure

### Documentation (this feature)

```text
specs/002-page-first-browsing/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── public-routes.md
│   └── copy-to-ai-payload.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Console/Commands/RebuildPageImagesCommand.php   # new: images for already published pages
├── Console/Commands/DemoSeedCommand.php            # unchanged flow, gains tiles via publish
├── Http/Controllers/PublicSite/
│   ├── HomeController.php                          # new
│   ├── PageBrowseController.php                    # new: /pages, /pages/{type}
│   ├── WebsiteController.php                       # new: /sites/{website}
│   ├── PageController.php                          # new: /sites/{website}/{page}
│   ├── SectionHubController.php                    # deleted
│   └── SectionController.php                       # deleted
├── Http/Presenters/
│   ├── PageCardPresenter.php                       # new
│   ├── PageDetailPresenter.php                     # new (sections + copy payload)
│   ├── SectionCopyPayload.php                      # new: versioned JSON
│   ├── SectionCardPresenter.php                    # deleted (image helper moves)
│   └── SectionDetailPresenter.php                  # deleted
├── Jobs/PublishPageJob.php                         # also stores page images
├── Models/Page.php                                 # images cast, scopePubliclyVisible
├── Services/Publishing/PageImageBuilder.php        # new: tiles + card via the same script
└── Services/PublicSite/PageBrowseFilters.php       # replaces SectionHubFilters

database/migrations/2026_12_11_000001_add_images_to_pages_table.php

resources/js/
├── pages/home.tsx                                  # replaces welcome.tsx for "/"
├── pages/pages/index.tsx                           # browse list
├── pages/sites/show.tsx                            # website page
├── pages/sites/page.tsx                            # page view
├── components/public/page-card.tsx
├── components/public/page-canvas.tsx               # tiles + outlines
├── components/public/section-list.tsx
├── components/public/copy-to-ai-button.tsx
├── lib/copy-to-ai.ts                               # clipboard + download fallback
├── lib/browse-url.ts                               # replaces hub-url.ts
└── pages/sections/*                                # deleted

tests/Feature/PublicSite/{HomeTest,PageBrowseTest,WebsitePageTest,PageViewTest,RemovedSectionRoutesTest}.php
tests/Feature/Publishing/PageImageBuilderTest.php
tests/Feature/Console/RebuildPageImagesCommandTest.php
```

**Structure Decision**: Same Laravel monolith. Public controllers stay single-action under `PublicSite`. Presenters own the public payload so the no-master-path rule is enforced in one place.

## Complexity Tracking

No violations.
