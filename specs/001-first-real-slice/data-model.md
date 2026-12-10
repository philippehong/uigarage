# Data model: First real slice

All tables have `id`, `created_at`, `updated_at`. Slugs are lowercase kebab-case.

## Taxonomy

| Table | Columns | Notes |
|---|---|---|
| `section_type_groups` | name, slug (unique), position | Navigation, Hero, Social proof... |
| `section_types` | section_type_group_id, name, slug (unique), position | Hero, Pricing table... |
| `page_types` | name, slug (unique), position | Home, Pricing... |
| `industries` | parent_id (nullable, self), name, slug (unique), position | 2 levels |
| `styles` | name, slug (unique), position | Minimal, Bold... |
| `color_buckets` | kind (`hue` or `tone`), name, slug (unique), swatch (nullable), position | 12 hues, 7 tones |
| `keywords` | name (unique), slug (unique), status (`approved` or `pending`) | Seeded starting vocabulary is approved |

Seeder matches on `slug` and only inserts missing rows, so renamed names survive.

## websites

| Column | Type | Rules |
|---|---|---|
| name | string | from domain if not given |
| slug | string unique | from name, `-2` suffix on clash, frozen once published |
| domain | string unique | cleaned host |
| industry_id, secondary_industry_id | FK industries nullable | |
| description | text nullable | |
| status | enum WebsiteStatus | queued, capturing, in_review, published, failed, skipped |
| claimed_by_station_id | FK stations nullable | |
| claimed_at | timestamp nullable | |
| published_at | timestamp nullable | |

Pivot `style_website` (style_id, website_id).

Transitions: queued -> capturing (next) -> in_review (finish with at least one page in review) or failed (finish with none) -> published (first page published). capturing older than 2 h -> reclaimed.

## pages

| Column | Type | Rules |
|---|---|---|
| website_id | FK | cascade |
| url | string | full URL |
| path | string | `/pricing`, `/` for home |
| slug | string | from path, `home` for `/`, unique per website |
| title | string nullable | |
| page_type_id | FK nullable | |
| description | text nullable | |
| status | enum PageStatus | queued, capturing, in_review, approved, published, failed, rejected |
| failed_step, failure_reason, failure_message | nullable strings | step and reason from the fixed lists |
| rejection_reason | text nullable | |
| is_truncated | bool | |
| low_confidence_count | unsigned int | cached |
| tagger_driver, tagger_model, prompt_version | nullable strings | |
| reviewed_by, reviewed_at | FK users, timestamp | |
| published_at | timestamp nullable | |

Unique (website_id, slug), unique (website_id, path).

Transitions: queued/capturing/failed/in_review -> in_review (result posted) ; queued/capturing/in_review -> failed (failure posted) ; in_review -> approved (editor) -> published (publish job) ; in_review -> rejected (editor).

## captures

| Column | Type |
|---|---|
| page_id | FK cascade |
| device | enum Device (desktop, tablet, mobile) |
| master_path | string (masters disk) |
| width, height | unsigned int, device px |
| css_width | unsigned int |
| density | unsigned tinyint |
| file_size | unsigned bigint |
| browser_version | string nullable |
| captured_at | timestamp |

Unique (page_id, device). The current capture is replaced in place in this slice.

## sections

| Column | Type | Notes |
|---|---|---|
| page_id | FK cascade | |
| position | unsigned int | order on the page, from 1 |
| slug | string | from type slug, `-2` on repeat, unique per page |
| section_type_id | FK | |
| title, description, layout_notes | strings/text nullable | |
| boxes | json | `{ "desktop": {"x":0,"y":0,"width":1440,"height":720}, ... }` CSS px |
| palette | json nullable | `[{"hex":"#0a2540","share":0.42}, ...]` |
| structured_data | json nullable | layout, tokens, copy, assets |
| landmark | string nullable | header, nav, main, section, footer, form |
| uncertain_fields | json nullable | from station |
| low_confidence_fields | json nullable | computed |
| ai_suggestions | json nullable | original AI values of edited fields |
| pending_keywords | json nullable | keywords not in the approved list |
| images | json nullable | `{ "desktop": {"thumb": "path", "large": "path"} }` public disk |
| is_hidden | bool | default false |
| published_at | timestamp nullable | |

Unique (page_id, slug), unique (page_id, position), index (section_type_id, published_at).

Pivots: `section_style`, `keyword_section`, `color_bucket_section` (with `role`: background, accent, tone).

## stations

| Column | Type |
|---|---|
| name | string |
| token_hash | string(64) unique |
| last_seen_at | timestamp nullable |
| revoked_at | timestamp nullable |

## Enums

- `Device`: desktop (1440 css, 2x), tablet (768, 2x), mobile (390, 3x)
- `CaptureStep`: discover, capture, segment, tag, colors
- `FailureReason`: robots_disallowed, opted_out, login_required, timeout, blocked, blank_page, overlay_not_closed, segment_failed, ai_invalid_output, ai_refused, ai_max_tokens, ai_budget_reached, storage_failed, publish_failed
