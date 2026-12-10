# Tasks: First real slice

**Input**: [spec.md](spec.md), [plan.md](plan.md), [data-model.md](data-model.md), [contracts/](contracts/)

Tests are mandatory (constitution I). `[P]` = can run in parallel (different files, no dependency).

## Phase 1: Setup

- [x] T001 Add `config/uigarage.php` (role, station server URL and token, capture command, claim timeout, image sizes) and the `masters` disk in `config/filesystems.php`
- [x] T002 [P] Register `routes/api.php` in `bootstrap/app.php`
- [x] T003 [P] Add sharp to npm dependencies, add Vitest, Testing Library and jsdom with a `test:unit` script (config lives in the `test` block of `vite.config.ts`, Vite+ reads it there)
- [x] T004 [P] SSR: already enabled in `config/inertia.php`; the `@inertiajs/vite` plugin builds the SSR bundle from `app.tsx`, so no `ssr.tsx` is needed (`npm run build:ssr`, verified the hub HTML renders on the server)

## Phase 2: Foundation (US1, catalog and taxonomy)

- [x] T010 Enums `Device`, `WebsiteStatus`, `PageStatus`, `CaptureStep`, `FailureReason`, `ColorBucketKind` in `app/Enums/`
- [x] T011 Migrations: taxonomy tables, stations, websites (+ style_website), pages, captures, sections (+ pivots)
- [x] T012 Models with `$fillable`, casts and relations: Website, Page, Capture, Section, Station, SectionTypeGroup, SectionType, PageType, Industry, Style, ColorBucket, Keyword
- [x] T013 [P] Factories for every model
- [x] T014 `TaxonomySeeder` with the PRD section 5 lists, idempotent by slug; call it from `DatabaseSeeder`
- [x] T015 [P] `App\Support\DomainNormaliser` and `App\Support\SlugAllocator`
- [x] T016 [P] Tests: `TaxonomySeederTest` (counts, groups, rerun safe, rename kept), `DomainNormaliserTest`, `SlugAllocatorTest`, model relation smoke test

## Phase 3: US2, editor queues a website

- [x] T020 Filament `WebsiteResource` (list with status badge, create with domain only, view pages relation)
- [x] T021 `Website::queueFromDomain()` creation logic (normalise, unique, name and slug)
- [x] T022 Filament `StationResource` (create shows token once, revoke action)
- [x] T023 Tests: editor creates website (clean domain, slug, queued), duplicate domain refused, member refused, admin creates and revokes station token

## Phase 4: US3, station API

- [x] T030 `AuthenticateStation` middleware (hashed bearer, revoked, last_seen_at)
- [x] T031 `StationClaimer` service + `NextController` (atomic claim, 2 h reclaim, home page created)
- [x] T032 `PageRegisterController` + Form Request (same host, no query, path normalise, page slug)
- [x] T033 `MasterUploadController` + Form Request (PNG, size, css_width per device, private disk path, dimensions)
- [x] T034 `StationResultWriter` + `PageResultController` + Form Request (validate all, one transaction, replace sections, slugs, keywords pending, color pivots, confidence rules, page in_review)
- [x] T035 `ConfidenceRules` support class
- [x] T036 `PageFailureController` + Form Request, `WebsiteFinishController`
- [x] T037 Tests: auth (missing, wrong, revoked), next (claim, empty, reclaim, no double claim), register page, master upload (happy, bad device width, not PNG, wrong state 409), result (happy, unknown type 422 with no DB change, box outside 422, missing master 422, repost replaces, approved page 409, pending keywords, low confidence), failure, finish
- [x] T038 Station client: `ServerApi` (HTTP with timeout and retry), `CaptureRunner` (Process, JSON), `StationWorker`, `station:work` command with `--once`
- [x] T039 Tests: station worker posts results and failures from a fake runner output, runner crash marks pages failed, refuses to run when role is server

## Phase 5: US4, review

- [x] T040 `PageResource` review queue (in_review default filter, oldest first, low-confidence count column)
- [x] T041 `ReviewPage` custom page: master with boxes, device tabs, section repeater (type, styles, keywords, title, description, hidden), website fields on first page
- [x] T042 `PageReviewService`: save edits keeping AI values, approve (state guard, reviewer, dispatch publish), reject (reason required)
- [x] T043 Admin-only master image route
- [x] T044 Tests: queue order and access, save keeps ai_suggestions, approve transitions and dispatches job, reject needs reason, approve refused from other states, master route refused to members and guests

## Phase 6: US5, publishing

- [x] T050 `resources/node/publish-images.mjs` (sharp crop, resize, watermark, WebP)
- [x] T051 `SectionImageBuilder` (download master to temp, call script, copy outputs to public disk, clean temp)
- [x] T052 `PublishPageJob` (approved only, tries and backoff, failed() saves reason, sets published_at on page, sections, website)
- [x] T053 Tests: job publishes with fake builder, refuses non-approved, failure keeps approved with reason, rerun is idempotent; builder test with faked Process; real script test when node and sharp exist

## Phase 7: US6 and US7, public pages

- [x] T060 `SectionCardPresenter` and `SectionDetailPresenter` (public disk URLs only)
- [x] T061 `SectionHubController` (`/sections`, `/sections/{type}`, filters, pagination, seo props)
- [x] T062 `SectionController` (`/sites/{website}/{page}/{section}`, 404 rules, more of same type)
- [x] T063 Public layout, header and footer, `SectionCard`, `FilterPills`, `DeviceTabs`, `Seo` head components
- [x] T064 Pages `sections/index.tsx` and `sections/show.tsx` with empty and full states
- [x] T065 Backend tests: hub lists only published visible, filters, unknown type 404, noindex rules, pagination keeps filters, section page props and 404s, no master path in any public prop
- [x] T066 Frontend tests: hub empty state with clear filters, cards render alt text, section page hides missing device tabs, seo helpers

## Phase 8: Polish

- [x] T070 Run `npm run check` and `php artisan test`, fix findings
- [ ] T071 Update `specs/README.md` (done) and log any non-obvious fix in `.ai/rules/lessons-*.md` (waiting for Philippe's OK, per the log-every-fix rule)
