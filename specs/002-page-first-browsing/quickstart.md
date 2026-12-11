# Quickstart: validate page-first browsing

## Prerequisites

Local stack running (README "Try it with demo data"): app at http://localhost:8090.

## Steps

1. `./vendor/bin/sail artisan migrate` (adds `pages.images`).
2. `./vendor/bin/sail artisan pages:rebuild-images` for pages published before this change, or `./vendor/bin/sail artisan demo:seed` on a fresh database.
3. Open http://localhost:8090. Expect page cards (Acme, Northwind, Globex), not Initech (in review).
4. Click "Browse all pages" then pick an industry. Expect fewer cards and `?industry=` in the URL. Pick a page type with no other filter: URL becomes `/pages/{type}`.
5. Open a card. Expect the full page, outlined sections with labels, and a section list. Click "Pricing table" in the list: it scrolls and highlights.
6. Click Copy to AI on a section, paste into Claude. Expect the watermarked image and the JSON from [contracts/copy-to-ai-payload.md](contracts/copy-to-ai-payload.md).
7. Open `/sites/acme/home#hero`: the hero is highlighted. Open `/sections` and `/sites/acme/home/hero`: both 404.

## Automated

- `php artisan test --filter=PublicSite` and `--filter=PageImageBuilder`
- `npm run test:unit`
- `npm run check` before the PR
