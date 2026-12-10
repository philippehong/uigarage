# Research: Page-first browsing and Copy to AI

## R1. How to make page tiles and the card image

- **Decision**: Reuse `resources/node/publish-images.mjs` unchanged. Tiles are crops of the full width in 3,000 CSS px bands (`pattern: true`, output width = capture CSS width, 1x). The card is a crop at the top, width = CSS width, height = 0.75 x width, output 640 px wide, no pattern.
- **Rationale**: The script already streams the master through sharp, clamps boxes, watermarks and writes WebP. No new contract to test. 3,000 CSS px at 1x stays far under the 16,383 px WebP limit and keeps each file small (about 150 to 400 KB).
- **Alternatives**: A new tiling script (more code, same result). 2x tiles (visitors get 1x by the watermark rule; Pro gets clean HD later through signed links).

## R2. Where page image paths live

- **Decision**: New nullable JSON column `pages.images`: `{device: {tiles: [{path, top, height}], card: path?, width, height}}`. Card only for desktop (fallback: first device with a capture).
- **Rationale**: Mirrors `sections.images`. Paths are id-based (`sites/{website_id}/pages/{page_id}/tiles/{device}-{n}.webp`), so a slug change never moves a file.
- **Alternatives**: A `page_tiles` table (more joins, no query need).

## R3. Pages published before this change

- **Decision**: `php artisan pages:rebuild-images {--page=}` rebuilds tiles and card for published pages. It never changes status. The page view falls back to "Images are being prepared" when `images` is null.
- **Rationale**: Philippe's local demo data was published before tiles existed. Re-running `demo:seed` also works, but the command keeps data.

## R4. Filters for pages

- **Decision**: Industry (website industry, parent includes children), page type (page column), style (website style OR any visible section style), color (any visible section in the hue bucket). One choice per category, as in spec 001. Counts per category with the other filters applied.
- **Rationale**: Styles are tagged on both websites and sections; a page "has" a style if either says so. Colors only exist on sections.
- **Alternatives**: Website styles only (misses section tags from capture).

## R5. Section outlines on the page view

- **Decision**: Boxes are stored in CSS px of the capture. The canvas lays tiles out at `width: 100%` and places outlines with percentages: `left = x / css_width`, `top = y / css_height`. One wrapper with `aspect-ratio: css_width / css_height` prevents layout shift while tiles load.
- **Rationale**: Works at any viewport width with no measuring, and SSR renders the right layout.

## R6. Copy to AI in the browser

- **Decision**: `navigator.clipboard.write([new ClipboardItem({'image/png': pngPromise, 'text/plain': jsonBlob})])`. The PNG is made by drawing the watermarked WebP (same origin) on a canvas. The `ClipboardItem` gets a Promise so Safari keeps the user gesture. On any failure (no `ClipboardItem`, permission denied, Firefox without image support) download `{website}-{page}-{section}.png` and `.json`, and say why in the toast.
- **Rationale**: PNG is the only image type every current browser writes to the clipboard. Safari drops the gesture if `write()` waits on a fetch first. Firefox supports `ClipboardItem` since 127; older versions fall back.
- **Alternatives**: Copy the image URL only (AI tools do not fetch it reliably). Server-made PNG (extra storage, same result).

## R7. Section anchor

- **Decision**: Each outline and list row has `id="{section-slug}"`. On load and on `hashchange`, the page view scrolls the outline into view (`scroll-margin-top` for the sticky header) and highlights it for 2 s. Unknown anchors do nothing.

## R8. Sitemap

- **Decision**: There is no sitemap yet. FR-014 is met by links only (no public link to a section URL). A sitemap is a later feature and will list websites and pages.

## R9. Removing section routes

- **Decision**: Delete the three routes, both controllers, both presenters, `SectionHubFilters`, `resources/js/pages/sections/*`, `section-card.tsx`, `hub-url.ts`, and their tests. Laravel then answers 404. A test asserts the three URL shapes return 404.
- **Rationale**: Philippe chose full removal; the site has not launched, so no redirects.
