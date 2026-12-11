# Tasks: Pro paywall

One PR per phase, merged before the next starts. [P] = can run in parallel inside the phase. Every task ships with its test.

## Phase 1: US1 billing (PR 1, `feature/pro-billing`)
- [x] T001 `config/billing.php` (monthly/yearly price ids, prices for display) + `.env.example` keys; `ProPlans` support class. Test: config read.
- [x] T002 `app/Features/ProBilling.php` flag (staff; every signed-in account outside production); add to frontend flag list. Test: on/off matrix.
- [x] T003 `User` uses `Billable`; `isPro()` = staff or `subscribed('pro')`; `Cashier::keepPastDueSubscriptionsActive()`. Test: isPro matrix (member, staff, active, grace, past due, ended).
- [x] T004 [P] `PricingController` + `pages/pricing.tsx` (SSR, plan switch yearly default, Free vs Pro, FAQ) per mockup. Test: 404 when flag off, props, Vitest switch.
- [x] T005 `CheckoutController` (verified only, Pro → Billing, Checkout with success/cancel URLs). Test: redirect with faked Cashier.
- [x] T006 `WelcomeController` + `pages/pro/welcome.tsx`, syncs status from session id. Test.
- [x] T007 `BillingController` + `PortalController` + `pages/settings/billing.tsx` (free, active, cancelling, past due, staff). Settings nav link. Test: each state.
- [x] T008 Webhook: Cashier route, logging listener with context only. Test: signed fixture updates status.
- [x] T009 Shared props `auth.plan`; Pro badge and Pricing link in the top bar; `ProLock` links to `/pricing` when flag on. Test: props + Vitest.
- [x] T010 Lint, types, full tests, PR, merge, Mac update.

## Phase 2: US2 style guide paywall (PR 2)
- [x] T011 `PaywallPopover` on locked download buttons and style card copy buttons (popover desktop, bottom sheet phone). Test: Vitest + 403 still on server.

## Phase 3: US3 saves (PR 3)
- [x] T012 `Saves` flag. Migrations `collections`, `collection_items` (morph map page/section). Models + factories. Test: uniques, cascades.
- [x] T013 Form Requests + `CollectionController`, `CollectionItemController` (owner scoped, pro on writes, limits). Test: scoping 404, 403 non-Pro, validation.
- [x] T014 `SavedState` one-query read in page view props. Test: query count.
- [x] T015 [P] `SavePopover` on page and section cards. Vitest.
- [x] T016 [P] `pages/saved/index.tsx`, `pages/saved/show.tsx` (locked when not Pro, empty, full states).
- [x] T017 Deleters remove saved items. Test.

## Phase 4: US4 MCP (PR 4)
- [x] T018 `Mcp` flag. `api` guard (passport), `HasApiTokens` + `OAuthenticatable`, Passport authorization view (styled), `routes/ai.php`.
- [x] T019 `UiGarageServer` + 4 tools reusing `BrowseFilters`, `SectionTextSearch`, `StyleGuideExporter`. Test each tool, published only.
- [x] T020 `ProGate` "needs Pro" answer; flag check per token owner. Test.
- [x] T021 `McpImageLinks` + `McpImageController` signed 24 h. Test: expiry, bad signature.
- [x] T022 `throttle:mcp` 120/min. Test.
- [x] T023 `pages/mcp/setup.tsx` + Connected apps + Disconnect. Test: revoke.

## Phase 5: US5 clean downloads (PR 5)
- [ ] T024 `CleanDownload`: Pro gets HD, no footer; others unchanged; clean URL never in non-Pro props. Test.

## Polish
- [ ] T025 Lessons in `.ai/rules`, DESIGN.md note (danger button text), memory update after each merge.
