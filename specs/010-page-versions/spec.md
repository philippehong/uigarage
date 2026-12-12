# 010 Page versions

Status: implemented (internal only, nothing public shows it).

## Why

Philippe, 2026-12-11:
- "We also want to keep the date we took each screenshot in the database.
  We don't want to show it now but to keep it internally."
- "Potentially we will take the picture of the website but a year later,
  we want to keep the previous version still."

## What

1. Every capture already stores its date (`captures.captured_at`, one per
   device). Nothing changes there.
2. Each time a page is published, a row is saved in `page_versions`:
   - `number` (1, 2, 3... per page)
   - `captured_at` (newest device date) and `published_at`
   - `captures`: device, master path, size, density, browser, date
   - `sections`: position, slug, type, title, description, boxes
3. Republishing the same pictures (an editor fixed a cut) refreshes the
   last version. New pictures add a version.
4. Before the station overwrites a master, any version that still points
   at it gets its own copy in `.../pages/{id}/versions/{n}/{device}.png`.
   Storage only grows when a page really gets a new picture.
5. Old public crops are not kept. They can be cut again from the kept
   master and the boxes.
6. `php artisan pages:record-versions` saves a first version for pages
   published before this spec. Safe to run twice.

## Not in scope

- Showing versions anywhere (admin or public).
- Deleting old versions.

## Plan

- Migration: new `page_versions` table only. No existing data changes.
- `App\Services\Versions\PageVersions`: `record()` and `keepMaster()`.
- Hooks: `PublishPageJob` (after publish) and `MasterUploadController`
  (before the file is stored).
- Tests: `tests/Feature/Versions/PageVersionsTest.php`.
