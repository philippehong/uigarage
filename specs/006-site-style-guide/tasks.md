# Tasks: Site style guides, fonts and text search

**Input**: [plan.md](plan.md), [spec.md](spec.md), [research.md](research.md), [data-model.md](data-model.md), [contracts/](contracts/)

**Tests**: Required by constitution principle I. Every behaviour task names its test.

**Start rule**: no task starts before the spec 005 search dialog PR is merged. Then one PR per phase, each from a fresh `main`, merged before the next starts.

## Phase 1: Setup (PR 1, branch `feature/style-guide`)

- [x] T001 Read DESIGN.md, `.ai/rules/lessons-*.md`, `.ai/rules/feature-flags.md`, spec 005's merged code (`BrowseFilters`, `global-search/`) before any change (no file change)
- [x] T002 Create `app/Features/StyleGuides.php` (`style-guides`, staff only, owner philippe, remove-by 2027-03-31), add to the frontend `FLAG_NAMES`, register `flag:` middleware if not yet there; test `tests/Feature/Features/StyleGuidesFlagTest.php` (staff on, member and guest off)
- [x] T003 Add `User::isPro()` (admin or editor) and `app/Http/Middleware/EnsurePro.php` aliased `pro` (403); share `auth.is_pro` with Inertia; test `tests/Feature/Auth/ProEntitlementTest.php`

## Phase 2: Foundational - fonts (PR 1)

- [x] T004 Migration `create_fonts_tables`: `fonts`, `font_page` per data-model.md; models `Font`, `Page::fonts()` (pivot role, weights, uses, file_host, is_uncertain), `Website::fonts()` through published pages
- [x] T005 [P] Create `app/Support/Fonts/FontName.php` (normalise + slug + system check, research R3); test `tests/Unit/Fonts/FontNameTest.php` with Next.js hashes, "Inter var", "Inter SemiBold", system stacks
- [x] T006 [P] Create `station/lib/fonts-source.mjs` (pure: host → source, Google `family=` parsing, icon-font skip) + `fonts-source.test.mjs`
- [x] T007 Create `station/lib/fonts.mjs` (in-page: families per text node with `document.fonts.check`, roles, weights, uses, stylesheet and font-file hosts) and call it in `station/capture.mjs` on desktop; post `fonts` per contracts/station-api.md
- [x] T008 Update `app/Http/Requests/Station/PageResultRequest.php` and `StationResultWriter` to validate and store `fonts` (optional; upgrade `unknown` source when a better one arrives); test in `tests/Feature/Station/PageResultFontsTest.php` (stored, old payload without fonts still passes, caps)
- [x] T009 Create `fonts:backfill` (`app/Console/Commands/FontsBackfillCommand.php`): families and roles from sections' layout tree, source unknown; test `tests/Feature/Console/FontsBackfillCommandTest.php`

## Phase 3: User Story 1 - Style guide (P1, PR 1)

**Goal**: `/sites/{website}/style-guide` with free and Pro parts and 4 downloads.
**Independent test**: fixture website with 3 pages → guide values match fixtures; visitor sees free parts and 403 on downloads; Pro gets 4 files.

- [x] T010 Migration + model `WebsiteStyleGuide` (data-model.md), `Website::styleGuide()`
- [x] T011 [P] [US1] `app/Services/StyleGuides/TypeScale.php` (R4) + `tests/Unit/StyleGuides/TypeScaleTest.php` on fixture trees
- [x] T012 [P] [US1] `ColorRoles.php` (R5, ΔE merge, bucket slug) + test
- [x] T013 [P] [US1] `SpacingScale.php` and radius/shadow tallies (R6) + test
- [x] T014 [P] [US1] `ButtonStyles.php` (filled vs outline from button leaves) + test
- [x] T015 [P] [US1] `StyleSummary.php` (template sentences, never empty, no AI) + test
- [x] T016 [US1] `StyleGuideBuilder.php`: publicly visible pages, desktop, non-hidden sections → JSON v1 (contracts/style-guide-json.md); test `tests/Feature/StyleGuides/StyleGuideBuilderTest.php` (hidden sections ignored, unpublished pages ignored, no paths or file hosts in output)
- [x] T017 [US1] `SpecimenCutter.php` through `MasterImageScript` (R7), AVIF under `sites/{id}/style-guide/`; test with a fixture master
- [x] T018 [US1] `app/Jobs/BuildStyleGuideJob.php` (unique per website, queue `publish`; deletes the guide when no published page is left); dispatch from `PublishPageJob` and from hide/unpublish in `PageReviewService`; tests in `PublishPageJobTest` and `tests/Feature/StyleGuides/BuildStyleGuideJobTest.php`
- [x] T019 [P] [US1] `style-guides:rebuild {--website=}` command + test
- [x] T020 [P] [US1] `StyleGuideExporter.php`: `designMd()`, `tailwind()`, `css()`, `json()` (R10); test output contains the guide's values; Vitest parses the CSS outputs with postcss (`resources/js/lib/style-exports.test.ts` on fixture files)
- [x] T021 [US1] `StyleGuideController` (`/sites/{website}/style-guide`, locked parts stripped for non-Pro) and `StyleGuideDownloadController` (`pro`, 4 formats, correct content types and filenames); routes per contracts/public-routes.md; test `tests/Feature/PublicSite/StyleGuidePageTest.php` (flag off 404, no guide 404, visitor sees no locked values, Pro sees all, downloads 403/200)
- [x] T022 [P] [US1] `resources/js/components/public/pro-lock.tsx` (blurred placeholder + one "Get Pro" button, "Pro is coming soon" until `/pricing` exists) + Vitest
- [x] T023 [US1] `resources/js/pages/sites/style-guide.tsx` and `components/public/style-guide/*` (summary, fonts, type scale with specimens, colour roles, spacing, radius, shadows, buttons, download menu); all four data states; Vitest `style-guide.test.tsx`
- [x] T024 [US1] Link "Style guide" from `sites/show.tsx` and the page view when the flag is on; update tests
- [ ] T025 [US1] `demo:seed` gives demo sites fonts and a built guide

## Phase 3b: User Story 6 - Page meta and social preview (P2, PR 2, branch `feature/page-meta`)

- [x] T043 [US6] Migration: `pages.meta_description`, `og_title`, `og_description` (string 500), `og_image` (json); `Page` casts, not fillable
- [x] T044 [P] [US6] `station/lib/meta.mjs` (pure parse of head tags, absolute URLs, `twitter:image` fallback) + `meta.test.mjs`; capture.mjs downloads the OG image (5 MB, image types, 10 s) and sends it with the result
- [x] T045 [US6] `PageResultRequest` + `StationResultWriter`: validate and store meta; resize OG image to max 1,200 px AVIF on the public disk; test `tests/Feature/Station/PageResultMetaTest.php` (stored, bad file type rejected, old payload still passes)
- [x] T046 [US6] `PageDetailPresenter` adds `social` (public image URL, OG title, OG description; no paths); `components/public/social-preview-card.tsx` on the page view, hidden when empty; PHPUnit + Vitest
- [x] T047 [US6] Review screen shows the meta and OG image read-only; test in the review screen test
- [x] T048 [US6] US3 indexes `original_title` and meta description with the page's sections (add to T031)
- [x] T049a [US6] Page type auto-fill (Philippe, 2026-12-11): address rules (incl. /homepage), then title, OG title and h1 rules (`App\Support\PageTypeGuesser`), then the AI for pages still untyped; `websites:autofill` and `pages:fetch-meta` backfill
- [x] T049 [US6] Auto-fill website details (Philippe, 2026-12-11): website description from the home page meta or OG description; the tagger (claude-cli or codex-cli, no API spend) suggests main industry, second industry and styles for the editor to confirm; backfill existing sites (Stripe, GitHub, Linear); tests

## Phase 4: User Story 2 - Font filter (P2, PR 3, branch `feature/font-filter`)

- [x] T026 [US2] Add `font` category to `BrowseFilters` (non-system fonts, counts, zero hidden; a system font only when it is a page's only font); test in `PageBrowseTest` and `SiteBrowseTest`
- [x] T027 [US2] Add the Fonts group to `/search/suggest` and the `font` type with Lucide `Type` to `global-search/filter-icon.tsx` and the type list; PHPUnit + Vitest
- [x] T028 [US2] Font pill and dropdown in the browse filter bar; Vitest

## Phase 5: User Story 3 - Text search (P3, PR 4, branch `feature/text-search`)

- [x] T029 [US3] (Done without Scout: `SectionTextSearch` uses MySQL FULLTEXT in boolean mode plus LIKE per word, LIKE alone on SQLite. One less package; swap to Scout later if we move to Meilisearch.) `composer require laravel/scout`, `config/scout.php` (driver `database`), `.env.example`; migration `sections.search_text` + MySQL-only full-text index
- [x] T030 [P] [US3] `station/lib/text.mjs` (R9) + Vitest on fixture DOM; `sections.mjs` adds `structured_data.text`; request validation (max 5,000) + test
- [x] T031 [US3] `Section` searchable (`toSearchableArray`, `shouldBeSearchable`, `SearchUsingFullText`); `search_text` filled in `StationResultWriter`; test visibility rules
- [x] T032 [P] [US3] `sections:index-text` (from layout tree + copy) + test
- [x] T033 [US3] (Order stays newest first, like /pages; relevance ranking left for later.) `app/Services/PublicSite/SectionTextSearch.php`: replaces spec 005's LIKE `q` in `BrowseFilters`/suggest/preview, returns pages with snippet and first matching section slug; tests (heading text in top 5, hidden/unpublished never, filters respected)
- [x] T034 [US3] Dialog "Words in screenshots" rows show the snippet; result links to the section anchor; Vitest

## Phase 6: User Story 4 - Style card (P4, PR 5, branch `feature/section-style-card`)

- [x] T035 [US4] Section style payload in `PageDetailPresenter` (tokens only, no paths); `StyleGuideExporter::forSection()`; tests
- [x] T036 [US4] (Desktop uses a right-side sheet instead of a popover; the card shows only with the `style-guides` flag on.) `components/public/section-style-card.tsx` (Style button beside Copy to AI, popover on desktop, sheet on mobile, Pro copy buttons, ProLock for others, hidden without data); Vitest

## Phase 7: User Story 5 - Sites using a font or colour (P5, PR 6, branch `feature/font-pages`)

- [x] T037 [US5] `FontController` (`/fonts/{font}`, 404 rules, noindex under 3, 24 per page) + `pages/fonts/show.tsx`; tests
- [x] T038 [US5] Guide links: font names → `/fonts/{slug}`, colours → `/sites?color={bucket}`; Vitest
- [x] T039 [US5] `/sitemap.xml` (SitemapUrls + SitemapController, cached 1 h) lists home, lists over the index threshold, websites, public pages, style guides when the flag is public, and font pages used by 3+ websites; `/robots.txt` is now a route naming it; test `tests/Feature/PublicSite/SitemapTest.php`

## Phase 8: Polish (each PR)

- [ ] T040 Update `specs/README.md`, `DESIGN.md` (pro-lock pattern) and lessons files for anything non-obvious
- [ ] T041 `npm run check` green; recommend `/speckit-verify` before each PR
- [ ] T042 Ask Philippe to pull `main` on his MacBook and recapture 1 site to check font sources (SC-001)

## Dependencies

Phase 1-2 block everything. US1 needs fonts (Phase 2). US2 needs fonts. US3 is independent of fonts but needs spec 005. US4 needs T020. US5 needs US1 and US2. US6 needs only Phase 1.
