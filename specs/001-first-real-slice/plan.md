# Implementation Plan: First real slice

**Branch**: `feature/first-real-slice` | **Date**: 2026-12-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/001-first-real-slice/spec.md`

## Summary

Add the catalog (websites, pages, captures, sections, taxonomy), a token-protected station API that receives masters and page results, a Filament review flow with approve and reject, a publish job that cuts watermarked WebP crops from the master with sharp, and two server-rendered public pages (Hub and Section) built with Inertia React and the DESIGN.md tokens.

## Technical Context

**Language/Version**: PHP 8.3+ (Laravel 13), TypeScript 5 (React 19), Node 22 for the image script

**Primary Dependencies**: Inertia 3, Filament 5, Horizon, Laravel Process, sharp (new npm dependency)

**Storage**: MySQL (SQLite in tests). Files on two disks: `masters` (private) and `public` (public crops). Local driver in dev, S3-compatible in production (Hetzner for masters, R2 for public), config only.

**Testing**: PHPUnit feature and unit tests, Vitest for React pages and helpers

**Target Platform**: Linux server (Forge, Hetzner) for the app; macOS station runs the same repo with `UIGARAGE_ROLE=station`

**Project Type**: Web application (Laravel monolith with Inertia React and Filament)

**Performance Goals**: Hub page under 300 ms server time at 10,000 sections (indexed queries, 24 per page). Result post under 2 s for a 30-section page.

**Constraints**: Masters can be 56 MB PNG and 40,000 px tall. Crops must stream through sharp, never GD. Clean files never reach public responses.

**Scale/Scope**: 50 websites for the first test, built for 10,000 websites and 500,000 sections.

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with the change | Every task in tasks.md pairs code with PHPUnit or Vitest tests. Station contract, review transitions, publishing and public pages all have feature tests. |
| II. Validate every input, scope every query | Station posts go through Form Requests. Station auth is a hashed token middleware. Admin is role-gated. Public queries only read `published` + not hidden. A test scans public props for master paths. |
| III. Self-documenting code | Every new file opens with a table of contents and section comments. |
| IV. Feature branch to main | Work on `feature/first-real-slice`, PR into `main`. |
| V. Local data is never disposable | Only additive migrations. Tests use `RefreshDatabase` on the testing DB. |
| VI. Nothing publishes without review | Only `PublishPageJob` sets `published_at`, and it refuses pages that are not `approved`. The station API cannot touch approved or published pages (409). Test enforced. |
| VII. One design system | Public pages use semantic token classes, pills, card radii, four states, light and dark. |

Result: pass, no violations. Re-checked after Phase 1 design: still pass.

## Project Structure

### Documentation (this feature)

```text
specs/001-first-real-slice/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── station-api.md
│   └── publish-images-script.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Enums/                  # Device, WebsiteStatus, PageStatus, ColorBucketKind, FailureReason, CaptureStep
├── Models/                 # Website, Page, Capture, Section, Station + taxonomy models
├── Support/                # DomainNormaliser, SlugAllocator, ConfidenceRules
├── Services/
│   ├── Station/            # StationResultWriter, StationClaimer
│   ├── Publishing/         # SectionImageBuilder (calls the Node script)
│   └── StationClient/      # Station side: ServerApi, CaptureRunner, StationWorker
├── Jobs/PublishPageJob.php
├── Http/
│   ├── Middleware/AuthenticateStation.php
│   ├── Controllers/Station/ # Next, PageCreate, MasterUpload, Result, Failure, Finish
│   ├── Controllers/Public/  # SectionHubController, SectionController
│   ├── Requests/Station/
│   └── Presenters/          # SectionCardPresenter (public-safe arrays)
├── Filament/
│   ├── Resources/           # WebsiteResource, StationResource, PageResource (review queue)
│   └── Pages/ReviewPage.php # custom review screen
├── Console/Commands/StationWorkCommand.php
database/migrations, database/seeders/TaxonomySeeder.php, database/factories/*
resources/node/publish-images.mjs
resources/js/pages/sections/{index,show}.tsx, resources/js/layouts/public-layout.tsx,
resources/js/components/public/*, resources/js/ssr.tsx
routes/api.php (station), routes/web.php (public)
tests/Feature/{Station,Review,Publishing,Public,Taxonomy}/*, tests/Unit/*
```

**Structure Decision**: Laravel monolith, same as the scaffold. Station client code lives in the same repo and only runs when `UIGARAGE_ROLE` is `station` or `both`.

## Key design decisions (see research.md)

1. Own hashed station tokens, not Sanctum.
2. Masters upload through the API, the server writes the private disk.
3. Crops and watermark built on the server at publish time by a Node sharp script through Laravel Process, JSON in and out.
4. One current capture per page and device in this slice. History comes with recapture.
5. Boxes stored in CSS px as JSON per device on the section. Image paths stored per device and size.
6. Public data goes through a presenter that only emits public-disk URLs.
7. Inertia SSR enabled with a `ssr.tsx` entry. Tests assert props, the quickstart checks real SSR HTML.

## Complexity Tracking

None.
