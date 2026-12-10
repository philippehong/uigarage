# Tasks: Page-first browsing and Copy to AI

**Input**: [plan.md](plan.md), [spec.md](spec.md), [research.md](research.md), [data-model.md](data-model.md), [contracts/](contracts/)

**Tests**: Required by constitution principle I. Every behaviour task has its test task.

## Phase 1: Setup

- [ ] T001 Read DESIGN.md, `.ai/rules/lessons-*.md` and the existing public layout `resources/js/layouts/public-layout.tsx` and `resources/js/components/public/filter-bar.tsx` before UI work (no file change)

## Phase 2: Foundational (blocks every story)

- [ ] T002 Add migration `database/migrations/2026_12_11_000001_add_images_to_pages_table.php`: `pages.images` json, nullable, after `description`
- [ ] T003 Update `app/Models/Page.php`: `images` cast to array, not fillable, phpdoc; add `scopePubliclyVisible()` (status published, `published_at` not null, website `published_at` not null, columns qualified); add `visibleSections()` helper (published, not hidden, ordered by position)
- [ ] T004 [P] Create `app/Services/Publishing/PageImageBuilder.php`: per captured device, tiles of 3,000 CSS px (`pattern: true`, output width = capture `css_width`) and, for desktop or else the first device, a 4:3 card (640 px wide, no pattern), through `resources/node/publish-images.mjs`; id-based paths `sites/{website_id}/pages/{page_id}/tiles/{device}-{n}.webp` and `.../card.webp`; returns the `images` array from data-model.md
- [ ] T005 Extract the shared temp-master and script-running code of `app/Services/Publishing/SectionImageBuilder.php` into `app/Services/Publishing/MasterImageScript.php` and use it from both builders
- [ ] T006 Update `app/Jobs/PublishPageJob.php`: build page images after section images, save `images` inside the publish transaction
- [ ] T007 [P] Test `tests/Feature/Publishing/PageImageBuilderTest.php`: tile count and tops for a tall page, card 4:3, paths id-based, files exist on the public disk, no master path in output
- [ ] T008 Update `tests/Feature/Publishing/PublishPageJobTest.php`: published page has `images` with tiles; a page-image failure keeps the page approved
- [ ] T009 [P] Create `app/Console/Commands/RebuildPageImagesCommand.php` (`pages:rebuild-images {--page=}`): rebuilds images for published pages only, never changes status; test in `tests/Feature/Console/RebuildPageImagesCommandTest.php`
- [ ] T010 [P] Create `app/Http/Presenters/PublicImage.php`: public URL for a stored path on the public disk (moved from `SectionCardPresenter::image`)

## Phase 3: User Story 1 - Browse real pages (P1)

**Goal**: Home and `/pages` show published page cards with filters.
**Independent test**: 3 published + 1 in review pages: exactly 3 cards; filters narrow; `/pages/pricing` indexable.

- [ ] T011 [P] [US1] Create `app/Services/PublicSite/PageBrowseFilters.php`: `industry` (parent includes children), `style` (website style OR visible section style), `color` (visible section in hue bucket), page type from the route; options with counts excluding own category, zero hidden; `isFiltered()` for noindex
- [ ] T012 [P] [US1] Create `app/Http/Presenters/PageCardPresenter.php`: website name/slug, page title, page type, card image URL (null when not built), page URL
- [ ] T013 [US1] Create `app/Http/Controllers/PublicSite/PageBrowseController.php` for `/pages` and `/pages/{pageType:slug}`: 24 per page, newest `published_at` first, `seo` with noindex rule from spec 001 (`config('uigarage.public')`)
- [ ] T014 [US1] Create `app/Http/Controllers/PublicSite/HomeController.php`: newest 12 page cards, link to `/pages`
- [ ] T015 [US1] Update `routes/web.php`: `home`, `pages.index`, `pages.type` per contracts/public-routes.md
- [ ] T016 [P] [US1] Create `resources/js/lib/browse-url.ts` (+ `browse-url.test.ts`): build `/pages`, `/pages/{type}` and query strings; replaces `hub-url.ts` (keep swatch helpers)
- [ ] T017 [P] [US1] Create `resources/js/components/public/page-card.tsx`: top-of-page image with fixed 4:3 ratio and skeleton, website name, page type pill
- [ ] T018 [US1] Create `resources/js/pages/pages/index.tsx`: filter bar (industry, style, page type, color), grid, pagination, empty state with "Clear filters", SEO
- [ ] T019 [US1] Create `resources/js/pages/home.tsx`: centered headline + search-free hero, newest page cards, "Browse all pages" link; remove `welcome.tsx` use for `/`
- [ ] T020 [P] [US1] Test `tests/Feature/PublicSite/PageBrowseTest.php`: only publicly visible pages, each filter, parent industry, page type route, unknown values ignored, noindex rules, counts
- [ ] T021 [P] [US1] Test `tests/Feature/PublicSite/HomeTest.php`: newest cards, no in-review page
- [ ] T022 [P] [US1] Vitest `resources/js/pages/pages/pages.test.tsx`: cards render, empty state, active filter pills

## Phase 4: User Story 1b - See a website's pages (P2)

- [ ] T023 [US1b] Create `app/Http/Controllers/PublicSite/WebsiteController.php` (`/sites/{website:slug}`, 404 when not published) and route `sites.show`
- [ ] T024 [US1b] Create `resources/js/pages/sites/show.tsx`: name, domain, industry, page cards
- [ ] T025 [P] [US1b] Test `tests/Feature/PublicSite/WebsitePageTest.php`: only published pages, 404 for unpublished/unknown website

## Phase 5: User Story 2 - See a page with its sections (P1)

**Independent test**: page with 7 sections shows tiles, 7 outlines, list click scrolls.

- [ ] T026 [US2] Create `app/Http/Presenters/PageDetailPresenter.php`: website, page, devices (width, height, tile URLs with top/height), visible sections in position order (slug, type, title, tags, box per device, copy payload, section image URL per device)
- [ ] T027 [US2] Create `app/Http/Controllers/PublicSite/PageController.php` (`/sites/{website:slug}/{page:slug}`, scoped bindings, 404 unless publicly visible) and route `sites.page`; SEO title "{Website} {page type} page", canonical page URL
- [ ] T028 [P] [US2] Create `resources/js/components/public/page-canvas.tsx`: wrapper with `aspect-ratio: width / height`, stacked tiles (`loading="lazy"` after the first), outlines placed with percentages, labels that do not overlap, `id` = section slug, highlight state
- [ ] T029 [P] [US2] Create `resources/js/components/public/section-list.tsx`: sticky list on desktop, bottom sheet on mobile, click scrolls and highlights
- [ ] T030 [US2] Create `resources/js/pages/sites/page.tsx`: header (website, page type, industry, styles, colors, link to website), device tabs when more than one device, canvas, list, "No sections marked on this page", "Images are being prepared" when `images` is null; hash handling (load + `hashchange`, 2 s highlight)
- [ ] T031 [P] [US2] Test `tests/Feature/PublicSite/PageViewTest.php`: props shape, hidden sections absent, 404 for in-review/rejected/other website, no `master_path` or masters disk path anywhere in props
- [ ] T032 [P] [US2] Vitest `resources/js/pages/sites/page.test.tsx`: outline percentages, device tabs only with 2+ devices, list click highlights, hash highlights

## Phase 6: User Story 3 - Copy a section to AI (P1)

- [ ] T033 [US3] Create `app/Http/Presenters/SectionCopyPayload.php` per contracts/copy-to-ai-payload.md (version 1, nulls and empty lists never missing, absolute `source` with anchor)
- [ ] T034 [P] [US3] Create `resources/js/lib/copy-to-ai.ts`: `ClipboardItem` with a PNG Promise (canvas from the watermarked WebP) plus `text/plain` JSON; fallback downloads `{website}-{page}-{section}.png` and `.json`; returns `copied` or `downloaded` with reason
- [ ] T035 [US3] Create `resources/js/components/public/copy-to-ai-button.tsx`: pill button, busy state, toasts "Copied image and details" or fallback message; used in the list and on outline hover/focus
- [ ] T036 [P] [US3] Vitest `resources/js/lib/copy-to-ai.test.ts`: success path, no `ClipboardItem`, permission denied, filenames
- [ ] T037 [P] [US3] Test `tests/Feature/PublicSite/SectionCopyPayloadTest.php`: every field present, no paths or ids, palette and tags, structured data passthrough

## Phase 7: User Story 4 - Section pages and search removed (P2)

- [ ] T038 [US4] Delete `SectionHubController.php`, `SectionController.php`, `SectionCardPresenter.php`, `SectionDetailPresenter.php`, `SectionHubFilters.php`, their routes, `resources/js/pages/sections/*`, `resources/js/components/public/section-card.tsx`, `resources/js/lib/hub-url.ts` (+ test), `tests/Feature/PublicSite/SectionHubTest.php`, `SectionPageTest.php`; move the brand font test to `HomeTest.php`
- [ ] T039 [US4] Update `resources/js/layouts/public-layout.tsx` navigation: Pages (`/pages`), no Sections link
- [ ] T040 [P] [US4] Test `tests/Feature/PublicSite/RemovedSectionRoutesTest.php`: `/sections`, `/sections/{type}`, `/sites/{w}/{p}/{s}` return 404; rendered home/pages/page HTML contain no `/sections` link

## Phase 8: Polish

- [ ] T041 Update `app/Console/Commands/DemoSeedCommand.php` only if needed so demo pages get tiles and a card (publish path); extend `tests/Feature/Console/DemoSeedCommandTest.php` to assert `pages.images`
- [ ] T042 [P] Update README "Try it with demo data" with the new URLs and `pages:rebuild-images`
- [ ] T043 Run `php artisan wayfinder:generate --with-form`, `npm run build:ssr`, `vp check`, `npx tsc --noEmit`, Pint, PHPStan, PHPUnit, Vitest; fix failures
- [ ] T044 Log lessons in `.ai/rules/lessons-*.md` and run `./scripts/sync-ai-rules.sh`

## Dependencies

- Phase 2 blocks everything. T005 before T004 finishes; T006 after T004.
- US1 (Phase 3) before US1b (shares card presenter) and before US4 (home replaces the hub as entry).
- US2 before US3 (button lives in the page view).
- US4 after US1 and US2, so the site never has zero entry points.

## Parallel examples

- Phase 2: T004, T009, T010 in parallel after T002/T003.
- US1: T011, T012, T016, T017 in parallel; tests T020 to T022 in parallel.
- US2: T028 and T029 in parallel after T026.

## Implementation strategy

MVP = Phase 2 + US1 + US2 (browse and see a page). Then US3 (Copy to AI), US1b, US4 removal, polish. One PR for the whole spec, as Philippe asked to run every Spec Kit step.
