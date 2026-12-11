# Research: First real slice

## 1. Station authentication

- **Decision**: A `stations` table with a name and a SHA-256 hash of a random 48-character token. A middleware reads the bearer token, hashes it, finds a non-revoked station, and records `last_seen_at`.
- **Rationale**: Sanctum is not installed and would add a second token system next to Passport. One machine, one token, revocable in the admin, is all we need.
- **Alternatives**: Sanctum personal tokens (extra package, tied to users), Passport client credentials (OAuth flow overhead for one machine).

## 2. Moving masters from station to server

- **Decision**: Multipart upload to `POST /api/station/pages/{page}/masters/{device}`. The server streams it onto the `masters` disk at `sites/{website}/pages/{page}/captures/{device}/master.png`.
- **Rationale**: No storage credentials on the Mac mini, one auth path, easy to test with `UploadedFile::fake()`. Home upload speed is fine for 50 sites.
- **Alternatives**: Pre-signed PUT URLs straight to the bucket. Faster for the bulk run, but needs S3 in tests. Kept as a later upgrade, the contract allows adding it.

## 3. Cropping and watermarking

- **Decision**: `resources/node/publish-images.mjs`, run by `Process::input(json)->run(['node', script])`. It reads the master from a temp path, extracts each box at the device density, resizes to 480 and 1440 px wide, composites an SVG watermark, writes WebP q85. PHP copies outputs to the public disk.
- **Rationale**: sharp streams libvips tiles and handles 2880 x 40,000 px images in low memory. GD would need about 460 MB per master. Same Process pattern as the station capture script.
- **Alternatives**: Imagick (not installed, memory hungry), building crops on the station (puts watermark logic on the home machine and breaks the "watermark at publish" rule).

## 4. Atomic claim of the next website

- **Decision**: In a transaction, select the oldest website that is `queued`, or `capturing` with `claimed_at` older than 2 hours, with `lockForUpdate()`, then update it. On SQLite (tests) the transaction is enough because writes are serialised.
- **Rationale**: Standard "claim a row" pattern that works on MySQL 8 and MariaDB.
- **Alternatives**: Redis lock per claim (another moving part), `SKIP LOCKED` (MySQL 8 only, not needed at 1 to 3 stations).

## 5. Idempotent result posts

- **Decision**: A result replaces the page's sections in one transaction: delete the page's existing sections (and pivots) and insert the new ones. Allowed only while the page is `queued`, `capturing`, `in_review` or `failed`.
- **Rationale**: A retried post after a network cut gives the same end state. Reviewed work (approved, published, rejected) is protected with 409.

## 6. Low confidence

- **Decision**: Computed on write and stored on the section as `low_confidence_fields` (array). Rules: fields listed by the station in `uncertain_fields`, plus a type check against the landmark hint (`footer` landmark must be Footer, `nav` or `header` landmark must be in the Navigation group, a form must be in Conversion, App and auth or Support groups). The page caches the count.
- **Rationale**: The review queue sorts and counts without heavy queries.

## 7. Public hub query

- **Decision**: Eloquent query on `sections` joined through `pages` to `websites`, filtered by `published_at not null`, `hidden = false`, type, and optional `whereHas` filters. Index on `(section_type_id, published_at)`. 24 per page with `paginate()->withQueryString()`.
- **Rationale**: Enough for the first thousands of sections. Meilisearch arrives with the search spec.

## 8. SSR

- **Decision**: Add `resources/js/ssr.tsx` using `createInertiaApp` with `renderToString`, set `inertia.ssr.enabled` to true. The `build:ssr` script already exists.
- **Rationale**: PRD decision: Inertia SSR for public pages.

## 9. Frontend tests

- **Decision**: Add Vitest, @testing-library/react, @testing-library/user-event and jsdom as dev dependencies with a `test:unit` script, as `.ai/rules/testing.md` requires. If vite-plus already bundles a test runner, use it through `vp test`.

## 10. Filament review screen

- **Decision**: `PageResource` lists the queue (status filter defaults to in_review). A custom resource page `ReviewPage` renders the master with boxes through a Blade view and an editable section list (Repeater over the `sections` relation) with Approve and Reject header actions. Masters are shown through an admin-only streaming route, because the masters disk is private.
- **Rationale**: Filament forms give validation, relation saving and keyboard-friendly selects for free. A custom Blade view handles the image overlay that Filament has no component for.
