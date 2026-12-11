# Data model: Pro paywall

## users (existing, additions from published Cashier migration)
- `stripe_id` (nullable, indexed), `pm_type`, `pm_last_four`, `trial_ends_at` (unused, no trial).
- Traits: `Billable`, `HasApiTokens`, implements `OAuthenticatable`.
- `isPro()`: staff role OR `subscribed('pro')`.

## subscriptions / subscription_items (Cashier, published)
- `type` = `pro`. `stripe_status`: active, past_due, canceled, incomplete... `ends_at` set when cancelling (grace period).
- One `pro` subscription per user; Checkout refuses to start a second (redirect to Billing).

## collections (new)
| Column | Type | Rules |
|---|---|---|
| id | bigint | |
| user_id | fk users, cascade delete | owner, every query scoped |
| name | string(60) | 1-60 chars, unique per (user_id, name) |
| items_count | via withCount | |
| timestamps | | `updated_at` touched when items change (last activity) |

Limit: 200 per user (validated in Form Request).

## collection_items (new)
| Column | Type | Rules |
|---|---|---|
| id | bigint | |
| collection_id | fk collections, cascade delete | |
| saveable_type | string | morph map: `page`, `section` only |
| saveable_id | bigint | must be published (page) or visible on a published page (section) |
| created_at | timestamp | |

Unique (collection_id, saveable_type, saveable_id). Index (saveable_type, saveable_id). Limit: 5,000 per collection.
When a page or section is deleted (`PageDeleter`, `WebsiteDeleter`) its items are deleted too. Unpublished items stay but are hidden from Saved and MCP.

## Passport tables (published)
- `oauth_clients` from dynamic registration (name shown under Connected apps).
- `oauth_access_tokens` / `oauth_refresh_tokens`: Disconnect revokes all tokens for that client and user.
- Last used: `oauth_access_tokens.updated_at` touched by a small middleware on `/mcp` (at most once a minute).

## State: Pro status
free → (Checkout paid) → active → (cancel in Portal) → cancelling (grace) → ended (free).
active → (renewal fails) → past_due (still Pro, banner) → active (fixed) or ended.
Collections: unlocked while Pro, locked (read-only list, no items opened) when not.
