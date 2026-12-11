# Data model: Site style guides, fonts and text search

## fonts (new)

| Column | Type | Notes |
|---|---|---|
| id | id | |
| name | string(120) | normalised, e.g. "Inter" |
| slug | string(140), unique | `/fonts/{slug}` |
| source | string(16) | google, adobe, fontshare, bunny, self_hosted, system, unknown |
| source_url | string(500), null | Google Fonts specimen page when known |
| is_system | boolean | system-ui, Arial, Helvetica, generic families |
| timestamps | | |

Source can improve over time: when a later capture knows the source and the stored one is `unknown`, it is updated.

## font_page (new)

| Column | Type | Notes |
|---|---|---|
| font_id | fk fonts, cascade | |
| page_id | fk pages, cascade | |
| role | string(16) | heading, body, button, code, other |
| weights | json | e.g. [400, 600] |
| uses | unsigned int | text nodes using it |
| file_host | string(255), null | where the files came from (not shown publicly) |
| is_uncertain | boolean | fallback guess (R1) |

Primary key (font_id, page_id, role). Index (font_id, page_id).

## website_style_guides (new)

| Column | Type | Notes |
|---|---|---|
| id | id | |
| website_id | fk websites, unique, cascade | |
| version | unsigned small int | JSON shape version, starts at 1 |
| data | json | see contracts/style-guide-json.md |
| page_count | unsigned int | published pages used |
| section_count | unsigned int | sections used |
| built_at | timestamp | |
| timestamps | | |

Deleted when the website has no published page left.

## sections (changed)

| Column | Change |
|---|---|
| search_text | new `text`, nullable. Full-text index on MySQL only. |
| structured_data.text | new key from the station (string, max 5,000) |

## users (unchanged)

`User::isPro()`: `role` is admin or editor. Billing spec adds `|| $this->subscribed('pro')`.

## Relationships

- Font hasMany page fonts; Page belongsToMany Font (pivot role, weights, uses).
- Website hasOne WebsiteStyleGuide; Website "uses" fonts through its published pages.
