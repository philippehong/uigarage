# Station API additions

`POST /api/station/pages/{page}/result` (existing). New optional fields; an older station that omits them still passes.

```json
{
  "fonts": [
    {
      "family": "Inter",
      "raw_family": "__Inter_a1b2c3",
      "role": "body",
      "weights": [400, 500, 600],
      "uses": 142,
      "source": "google",
      "file_host": "fonts.gstatic.com",
      "uncertain": false
    }
  ],
  "sections": [
    { "...": "existing fields", "structured_data": { "text": "Start your free trial ..." } }
  ]
}
```

Validation: `fonts` max 20; `family` string max 120; `role` in heading, body, button, code, other; `weights.*` integer 1-1000; `uses` integer min 0; `source` in the R2 list; `file_host` max 255; `structured_data.text` string max 5,000.

## Page meta (US6)

The page `<title>` keeps travelling as the existing `title` field (stored as `original_title`).

```json
{
  "meta": {
    "description": "Stripe is a financial services platform...",
    "og_title": "Stripe | Financial Infrastructure...",
    "og_description": "...",
    "og_image": "https://images.stripeassets.com/.../og.png",
    "h1": "Financial infrastructure to grow your revenue"
  }
}
```

Every field is optional. Text is cut to 500 characters on the server rather than refused, so a long description never costs the whole page. `og_image` is kept only when it is an http(s) address of at most 2,048 characters. `h1` is not stored: it only feeds the page type rules when the station sent no `page_type`.

Changed in build (2026-12-11): the station sends only the OG image address. The server downloads it in `FetchOgImageJob` (max 5 MB, `image/*` only, 10 s), stores a copy of at most 1,200 px wide as AVIF at `sites/{website}/pages/{page}/og.avif`, and downloads again only when the address changes. This keeps the result upload unchanged and lets `pages:fetch-meta` backfill old pages the same way.

## Font fallback (spec 012)

Each `fonts` entry may carry `"fallback": "sans-serif"`: the last CSS generic family of the stack (`serif`, `sans-serif`, `monospace`, `cursive`, `fantasy`, `system-ui`...), or null. The server uses it to guess the font's category when Google's tags and the font's name say nothing. Optional; max 40 characters.
