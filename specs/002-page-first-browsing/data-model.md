# Data model: Page-first browsing and Copy to AI

## Changes

### pages (existing table)

| Column | Type | Notes |
|---|---|---|
| images | json, nullable | Set only by `PublishPageJob` and `pages:rebuild-images`. Null until built. |

`images` shape:

```json
{
  "desktop": {
    "width": 1440,
    "height": 9200,
    "tiles": [
      {"path": "sites/3/pages/12/tiles/desktop-0.webp", "top": 0, "height": 3000},
      {"path": "sites/3/pages/12/tiles/desktop-1.webp", "top": 3000, "height": 3000}
    ],
    "card": "sites/3/pages/12/card.webp"
  },
  "mobile": {"width": 390, "height": 14100, "tiles": [...]}
}
```

`width` and `height` are CSS px of that capture. `card` exists on one device only (desktop, else the first device captured).

### Page model

- Cast `images` to array.
- New scope `publiclyVisible()`: `status = published`, `published_at` not null, website `published_at` not null.

### Section (unchanged columns)

- Public identity on the page is its `slug` (unique per page), used as the anchor.
- Visible = `published_at` not null and `is_hidden` false.

## Lifecycle

No status changes. Publishing order in `PublishPageJob`: section images, then page images, then one transaction that sets `images` and `published_at`. If page images fail, the job fails as today and the page stays approved.

## Public payloads

- Page card: website name and slug, page title, page type, card image URL, page URL.
- Page detail: website, page, devices with tiles (URLs, top, height, width, height), sections in position order with box per device, labels, tags, and a `copy` object (see [contracts/copy-to-ai-payload.md](contracts/copy-to-ai-payload.md)).
- Never: `master_path`, raw storage paths, internal ids, review fields.
