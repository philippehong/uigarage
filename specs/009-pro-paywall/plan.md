# Implementation Plan: Pro paywall (billing, style guide exports, saves, MCP)

**Branch**: one branch per user story from `main`, `feature/pro-paywall` holds the docs | **Date**: 2026-12-11 | **Spec**: [spec.md](spec.md) | **Mockups**: https://claude.ai/artifact/1dfMwvYfW4N3TdXrCtNXS9

## Summary

Wire the packages spec 001 installed but left idle. Cashier turns `User::isPro()` into "staff or paying". Checkout and the Customer Portal do every money step, so UI Garage builds no card form. The style guide exports already check `pro`, so US2 is mostly the paywall popover. Saves add two tables and one popover. MCP uses `laravel/mcp` with Passport OAuth, four read-only tools, signed 24h clean image links and a rate limiter. Each story ships dark behind its own release flag.

Build order = story order. One PR per story, merged before the next starts.

| PR | Story | Ships |
|---|---|---|
| 1 | US1 | `pro-billing` flag, Billable, prices in config, `/pricing`, Checkout, Billing page (4 states), Portal, webhooks, `/pro/welcome`, Pro badge |
| 2 | US2 | Paywall popover on locked downloads and copy buttons, links to `/pricing` |
| 3 | US3 | `saves` flag, `collections` + `collection_items`, Save popover, `/saved`, `/saved/{collection}` |
| 4 | US4 | `mcp` flag, Passport `api` guard, OAuth routes + Allow screen, MCP server + 4 tools, signed image links, limiter, `/mcp-setup`, Disconnect |
| 5 | US5 | Clean HD downloads for Pro, footer kept for others |

## Technical Context

**Language/Version**: PHP 8.4 (Laravel 13), TypeScript 5 (React 19)

**Primary Dependencies**: Already installed: `laravel/cashier` 16.12 (Stripe), `laravel/passport` 13.13, `laravel/mcp` 1.3, Pennant (array store, class flags). No new packages.

**Storage**: Cashier tables (`subscriptions`, `subscription_items`, user `stripe_id`, `pm_type`, `pm_last_four`, `trial_ends_at`, migrations already published). New `collections`, `collection_items`. Passport tables already published (`oauth_clients`, `oauth_access_tokens`, `oauth_refresh_tokens`, `oauth_auth_codes`, `oauth_device_codes`).

**Testing**: PHPUnit: isPro matrix, Checkout redirect (Cashier faked through `Cashier::$customerModel` + HTTP fakes, no Stripe network), signed webhook fixtures, routes with flags on/off, Pro vs member vs guest, collection scoping, MCP tools through `laravel/mcp` test helpers (`Server::actingAs()->tool()`), 24h link expiry, rate limit. Vitest: pricing switch, Save popover state, billing state cards.

**Target Platform**: Laravel app on Forge/Hetzner. Stripe test mode until launch.

**Project Type**: Web application (Laravel monolith, Inertia React SSR, Filament admin).

**Performance Goals**: Page view reads saved state in one query (FR-016). MCP `search_pages` under 500 ms at 50,000 pages (reuses `SectionTextSearch` and `BrowseFilters`). Pro status after payment within 10 s (webhook, plus a sync on the success redirect).

**Constraints**: No secrets in code or logs. No Stripe calls in CI. Clean master paths never in non-Pro props. MCP read only. No paid AI.

**Scale/Scope**: Up to 10,000 accounts, 200 collections and 5,000 items each.

## Constitution Check

| Principle | How this plan meets it |
|---|---|
| I. Tests ship with the change | Every task names its test. Each route tested with flag on/off and Pro/non-Pro (FR-027). |
| II. Validate every input, scope every query | Form Requests for every write. Collections queried through `$user->collections()`. MCP tools validate input schemas and read only published rows. |
| III. Self-documenting code | Every new file opens with a table of contents. |
| IV. Feature branch to main | `feature/pro-billing`, `feature/style-guide-paywall`, `feature/saves`, `feature/mcp-server`, `feature/clean-downloads`. |
| V. Local data is never disposable | Additive migrations only. Cashier and Passport migrations are already in the repo. |
| VI. Nothing publishes without review | Saves and MCP read only published pages and visible sections. Nothing new publishes. |
| VII. One design system | Pricing, Billing, Saved, MCP setup and the OAuth Allow screen use DESIGN.md tokens and the approved mockups. |

Result: pass. Flags hide unreleased features; Pro is an entitlement in `isPro()`. Both are used, each for its own job.

## Project Structure

### Documentation

```text
specs/009-pro-paywall/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── routes.md
│   └── mcp-tools.md
├── checklists/requirements.md
└── tasks.md
```

### Source Code

```text
app/Features/{ProBilling,Saves,Mcp}.php           # release flags (staff, plus every signed-in account outside production)
app/Models/User.php                                # Billable, OAuthenticatable, HasApiTokens; isPro(); collections()
app/Models/{Collection,CollectionItem}.php
app/Support/Billing/ProPlans.php                   # monthly/yearly price ids from config/billing.php
app/Http/Controllers/Billing/{PricingController,CheckoutController,BillingController,PortalController,WelcomeController}.php
app/Http/Controllers/Saves/{CollectionController,CollectionItemController}.php
app/Http/Requests/Saves/*.php
app/Services/Saves/SavedState.php                  # one query: which collections hold which page/section ids
app/Listeners/Billing/LogStripeWebhook.php         # context only, no secrets
app/Mcp/Servers/UiGarageServer.php
app/Mcp/Tools/{SearchPages,GetPage,GetSection,GetStyleGuide}.php
app/Mcp/Support/{ProGate,McpImageLinks}.php        # "needs Pro" answer; 24h signed clean image URLs
app/Http/Controllers/Mcp/{McpSetupController,ConnectedAppController,McpImageController}.php
app/Services/Downloads/CleanDownload.php           # US5: HD, no footer, Pro only
config/billing.php
routes/web.php, routes/ai.php                      # ai.php: Mcp::oauthRoutes(), Mcp::web('/mcp', ...)
resources/views/mcp/authorize.blade.php            # Allow screen, inline styles per DESIGN.md
resources/js/pages/{pricing,pro/welcome,settings/billing,saved/index,saved/show,mcp/setup}.tsx
resources/js/components/public/{save-popover,paywall-popover,pro-badge,plan-switch}.tsx
```

**Structure Decision**: Same monolith. Stripe stays behind Cashier; UI Garage code only reads `subscribed()` states. MCP tools reuse the public search and presenter classes, so MCP and the site return the same data.

## Dependencies and side effects

- Philippe adds Stripe test keys (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`) and two price ids to his `.env` to test checkout. Asked only when PR 1 is ready.
- `stripe listen --forward-to localhost:8090/stripe/webhook` locally for webhooks (Stripe CLI on his Mac).
- Passport needs keys: `php artisan passport:keys` once per environment (not committed).
- After each merge locally: `migrate`; after PR 4 also `passport:keys`.
- Existing `ProLock` "Pro is coming soon" stays as the fallback while `pro-billing` is off.

## Complexity Tracking

No violations.
