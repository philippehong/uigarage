# Station API contract (v1)

Base: `{APP_URL}/api/station`. Every call sends `Authorization: Bearer {station token}` and `Accept: application/json`.

Errors: `401` bad or revoked token, `404` unknown id, `409` wrong state, `422` validation with Laravel's `{message, errors}` body.

## POST /next

Claims the next website.

- `204` no work.
- `200`:

```json
{
  "website": {"id": 12, "domain": "linear.app", "name": "Linear"},
  "pages": [{"id": 40, "url": "https://linear.app/", "path": "/"}]
}
```

## POST /websites/{website}/pages

Registers a page the station discovered. Returns the existing page when the path is already known.

Body: `{"url": "https://linear.app/pricing"}` (same host as the website, no query string).

`201` or `200`: `{"id": 41, "url": "https://linear.app/pricing", "path": "/pricing", "slug": "pricing"}`

`409` when the website is not claimed (status capturing).

## POST /pages/{page}/masters/{device}

Multipart. `device` is desktop, tablet or mobile.

| Field | Rule |
|---|---|
| master | required PNG, max 200 MB |
| css_width | required int, matches the device (1440, 768, 390) |
| density | required int 1 to 3 |
| browser_version | nullable string max 64 |

`201`: `{"capture_id": 77, "device": "desktop", "width": 2880, "height": 14400}`

`409` if the page is approved, published or rejected.

## POST /pages/{page}/result

JSON. Every device named in a box must have a master uploaded first.

```json
{
  "title": "Pricing | Linear",
  "page_type": "pricing",
  "is_truncated": false,
  "tagger": {"driver": "claude-cli", "model": "sonnet-5.5", "prompt_version": "v1"},
  "sections": [
    {
      "position": 1,
      "section_type": "navbar",
      "title": "Main navigation",
      "description": "Dark navbar with logo left, five links and a sign up button.",
      "layout_notes": "Logo left, links centered, two buttons right.",
      "landmark": "header",
      "boxes": {
        "desktop": {"x": 0, "y": 0, "width": 1440, "height": 72},
        "mobile": {"x": 0, "y": 0, "width": 390, "height": 64}
      },
      "styles": ["minimal"],
      "keywords": ["sticky header", "dark hero"],
      "palette": [{"hex": "#08090a", "share": 0.81}],
      "colors": {"background": "black", "accent": "purple", "tones": ["dark"]},
      "structured_data": {"layout": {}, "tokens": {}, "copy": {}, "assets": []},
      "uncertain_fields": ["styles"]
    }
  ]
}
```

Rules: 1 to 60 sections, positions unique, `section_type`, `page_type`, `styles`, color slugs must exist. Boxes are whole CSS px, `width` and `height` at least 1, inside the master (`x + width <= css_width`, `y + height <= master height / density`). Keywords: 0 to 15, lowercase, max 40 chars. Unknown keywords are kept as pending.

`200`: `{"page_id": 41, "status": "in_review", "sections": 12, "low_confidence": 3}`

## POST /pages/{page}/failure

```json
{"step": "capture", "reason": "blocked", "message": "HTTP 403 from Cloudflare"}
```

`200`: `{"page_id": 41, "status": "failed"}`

## POST /websites/{website}/finish

The station is done with this website. Website goes to `in_review` if any page is in review or later, else `failed`. Pages still queued or capturing are marked failed with reason `timeout`.

`200`: `{"website_id": 12, "status": "in_review"}`

## AI steps after a website

Only when the station has an AI driver (`STATION_AI_DRIVER=claude-cli` or `codex-cli`). The server has no Claude Code, so it hands out the questions and applies the answers. All three need the station that captured the website last, else `409`.

### POST /websites/{website}/ai-tasks

Runs the free auto-fill rules, then lists what is left for the AI: one `autofill` question for the website (industry, styles, untyped pages) and one `type_check` question per page in review not yet checked (`pages.type_checked_at` is null). Empty when the server has its own AI driver.

`200`:

```json
{"tasks": [
  {"kind": "autofill", "id": 12, "system": "You tag websites...", "user": "{...facts...}", "schema": {"type": "object"}},
  {"kind": "type_check", "id": 41, "system": "You check the section types...", "user": "{...}", "schema": {"type": "object"}}
]}
```

The station runs each with its CLI (system prompt, user text on stdin, JSON schema) and posts the JSON it gets back.

### POST /websites/{website}/autofill-answer

```json
{"driver": "claude-cli", "answer": {"industry": "payments", "second_industry": null, "styles": ["minimal"], "page_types": [{"page_id": 41, "page_type": "pricing"}]}}
```

Only empty fields are filled, unknown slugs are dropped. `200`: `{"filled": ["industry", "styles", "page_type:41"]}`

### POST /pages/{page}/type-check-answer

```json
{"driver": "claude-cli", "answer": {"sections": [{"id": 301, "type": "testimonials", "sure": true}]}}
```

Only `sure` answers change a type, never one an editor chose. Marks the page checked. `200`: `{"changed": 1}`

### Font categories (spec 012)

A station that sends `{"kinds": ["autofill", "type_check", "font_categories"]}` with `ai-tasks` may also get one `font_categories` question per website: the site's fonts that have no category or only a CSS-fallback guess. A station that sends no `kinds` never gets it, because older stations post unknown kinds to the type-check address.

### POST /websites/{website}/font-categories-answer

```json
{"driver": "claude-cli", "answer": {"fonts": [{"slug": "sohne", "category": "sans-serif", "subcategory": "Grotesque"}]}}
```

Categories: `sans-serif`, `serif`, `slab-serif`, `monospace`, `script`, `display`. Only fonts still empty or with a CSS guess change; Google tags, name rules and editor choices are kept. `200`: `{"changed": 1}`
