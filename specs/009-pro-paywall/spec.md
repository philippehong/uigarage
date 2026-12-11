# Feature Specification: Pro paywall (billing, MCP, style guide downloads, saves)

**Feature Branch**: `feature/pro-paywall` (spec), then one branch per user story

**Created**: 2026-12-11

**Status**: Draft

**Input**: Philippe (2026-12-11): "Can we continue the rest of the feature list that we agreed on doing afterward? If there is any design work, make sure you run the skills and create a mockup. We want to have behind a paywall: MCP; Design.md, save tailwind css etc.; Save shots." Decided earlier (PRD v2, 2026-12-10): Pro is $10 a month or $50 a year, paid with Stripe, no free MCP trial, clean HD images for Pro.

**Mockups**: "UI Garage Pro paywall mockups" https://claude.ai/artifact/1dfMwvYfW4N3TdXrCtNXS9 (source in project files `design/pro-mockups/`). Screens: pricing, page with Save and a locked style card, style guide downloads, Saved (collections), one collection, account billing (free, Pro, cancelling, payment failed), MCP setup, welcome to Pro.

## Context

UI Garage is free to browse. Three things are worth paying for, and none of them is open to customers yet:

1. **MCP.** A person's own agent (Claude, Claude Code, Cursor, any MCP app) searches UI Garage and gets back real pages and sections: the screenshot, the structured section data (layout, copy, tokens) and the site's style guide. No code generation (decided 2026-12-10): the agent writes the code.
2. **Style guide exports.** Spec 006 built style guides, the 4 downloads (DESIGN.md, Tailwind, CSS, tokens.json) and the section style card copy buttons. They already check `User::isPro()`, which today means staff only.
3. **Saves.** Save pages and sections to personal collections.

Plus clean images: Pro downloads have no "Found on UI Garage" footer.

`User::isPro()` and the `pro` middleware are the single Pro check (spec 006, FR-026). This spec makes them answer yes for an active subscription, and adds the billing to get one.

## Clarifications

### Session 2026-12-11

Philippe was reviewing the mockups, so these use the recommended defaults. Each one is easy to change before code starts.

- Q: Do free accounts get any saves? → A: No. Saves are Pro only, as Philippe asked. (The old v1 mockup gave free accounts 3 collections; dropped.)
- Q: What happens to collections when Pro ends? → A: They are kept, locked. The Saved page shows a "Start Pro again" message. Nothing is deleted.
- Q: Is there a free trial? → A: No (decided 2026-12-10). The free plan is the trial.
- Q: How does billing work? → A: Stripe Checkout for the purchase, Stripe Customer Portal for card changes, plan switches, invoices and cancelling. UI Garage builds no card form. Stripe test mode until Philippe gives live keys.
- Q: Who counts as Pro? → A: Anyone with an active subscription (including one that is cancelled but not yet ended, and one in Stripe's payment retry window), plus Admins and Editors. Staff stay Pro for good, so review and testing never need a card.
- Q: How does an MCP app sign in? → A: OAuth 2.1 with dynamic client registration through Passport, which `laravel/mcp` supports. The person adds the server address, signs in to UI Garage in the browser and presses Allow. No key to copy.
- Q: What does a free or lapsed account get from MCP? → A: Sign-in works, but every tool answers with one text message: "MCP needs UI Garage Pro" and the pricing link. No data.
- Q: Which MCP tools? → A: Four, read only: `search_pages`, `get_page`, `get_section`, `get_style_guide`. Images are clean HD links that expire after 24 hours (PRD).
- Q: Is there a usage limit on MCP? → A: Yes, 120 tool calls a minute per person, to stop runaway agents. No monthly cap.
- Q: Are the style guide pages themselves Pro? → A: No. Reading a style guide stays as spec 006 built it (summary, fonts, colours free; the rest blurred). Downloads and copy buttons are Pro.
- Q: How is it released? → A: One release flag per story (`pro-billing`, `saves`, `mcp`), staff only until launch, like `style-guides`. Outside production (UIGARAGE_PREVIEW_FLAGS) they are on for everyone, so Philippe can test checkout with a normal member account locally and on staging (staff are already Pro, so they never see Checkout). Launch = the flag class returns true for everyone, then the flag is deleted a week later.
- Q: Prices in other currencies, VAT? → A: USD only. Stripe Tax is off for now; Philippe turns it on in Stripe before launch if he needs it.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Buy Pro and manage it (Priority: P1)

A designer opens Pricing, picks yearly or monthly, pays on Stripe and lands on "You have Pro". Later they change their card, switch plan or cancel from Account > Billing, which opens Stripe.

**Why this priority**: Nothing else can be sold without it, and it makes `isPro()` real for customers.

**Independent Test**: In Stripe test mode, a free account completes Checkout with a test card, the webhook arrives, and the account is Pro. Cancelling in the portal keeps Pro until the period ends.

**Acceptance Scenarios**:

1. **Given** a visitor on `/pricing`, **When** they press "Start Pro yearly", **Then** they are asked to log in or sign up first, then sent to Stripe Checkout for $50 a year.
2. **Given** a free account, **When** Checkout succeeds, **Then** they land on `/pro/welcome` and `isPro()` answers yes as soon as the webhook is processed (the welcome page waits for it, up to a few seconds, before saying "You have Pro").
3. **Given** a Pro account, **When** they open Account > Billing, **Then** they see the plan, the renewal date and price, the card, and "Manage billing", which opens the Stripe Customer Portal.
4. **Given** a Pro account that cancels in the portal, **When** they come back, **Then** Billing shows "Ends on {date}" and a "Keep Pro" button, and they stay Pro until that date.
5. **Given** a failed renewal, **When** Stripe is retrying, **Then** Billing shows "Your last payment failed" with "Update card", and they stay Pro during the retry window. When Stripe gives up, Pro ends.
6. **Given** a Pro account, **When** they open `/pricing`, **Then** the Pro plan says "Manage billing" instead of a buy button.
7. **Given** someone already Pro, **When** they try to start a second Checkout, **Then** they are sent to Billing instead.

---

### User Story 2 - Style guide downloads and copy for Pro (Priority: P2)

A Pro member downloads a site's DESIGN.md, Tailwind theme, CSS or tokens, and copies one section's styles. A free account sees the same buttons with a lock, and pressing one opens a small "Download with Pro" popover with "Start Pro".

**Why this priority**: The feature is built (spec 006). This story only opens it to paying members and adds the paywall moments.

**Independent Test**: A subscribed (non-staff) account downloads all 4 files and sees copy buttons on a style card. A free account gets the popover and a 403 on direct download URLs.

**Acceptance Scenarios**:

1. **Given** a subscribed member, **When** they open a style guide, **Then** the 4 downloads work, as they do for staff today.
2. **Given** a free account or visitor, **When** they press a download card, **Then** a popover anchored to it explains the download is Pro and links to `/pricing` (plus Log in for visitors). No file is sent.
3. **Given** a free account, **When** they open a section's style card, **Then** values are blurred and one "Start Pro" button shows, as in the mockup.
4. **Given** any non-Pro request to a download URL, **Then** the answer is 403.

---

### User Story 3 - Save pages and sections to collections (Priority: P2)

A Pro member presses Save on a page or a section, picks one or more collections (or makes a new one) in a popover, and finds everything later under Saved.

**Why this priority**: The everyday reason to stay subscribed.

**Independent Test**: A Pro member saves a section to a new collection from the page view; it appears in `/saved/{collection}`; removing it there takes it out; a free account gets the paywall popover and a 403 from the save endpoint.

**Acceptance Scenarios**:

1. **Given** a Pro member on a page view, **When** they press Save on a section, **Then** a popover lists their collections with a tick on the ones holding it, and a "New collection" field.
2. **Given** the popover, **When** they tick a collection, **Then** the item is saved at once (optimistic), a toast says "Saved to {name}" with Undo, and the Save button shows "Saved".
3. **Given** a failure saving, **Then** the tick rolls back and an error toast shows.
4. **Given** `/saved`, **When** a Pro member opens it, **Then** they see their collections as cards (4-image mosaic, name, item count), newest activity first, plus "New collection". Empty, loading and error states exist.
5. **Given** `/saved/{collection}`, **Then** they see its items (pages and sections, tabs All / Pages / Sections), can remove an item (toast with Undo), rename the collection and delete it (confirm dialog).
6. **Given** a free account or visitor, **When** they press Save, **Then** they get the "Save with Pro" popover. `/saved` shows a "Save pages and sections with Pro" empty state.
7. **Given** a member whose Pro ended, **When** they open `/saved`, **Then** their collections are kept but locked, with "Start Pro again".
8. **Given** another person's collection id, **When** anyone requests it, **Then** the answer is 404.
9. **Given** a page or section that is unpublished or deleted later, **Then** it disappears from collections without errors (deleted items go; unpublished items are hidden until published again).

---

### User Story 4 - UI Garage in your agent over MCP (Priority: P1)

A Pro member adds `https://{domain}/mcp` to Claude, Claude Code or Cursor, signs in to UI Garage once, and asks their agent for UI. The agent searches pages and gets screenshots, section data and style guides.

**Why this priority**: The headline Pro feature in the PRD.

**Independent Test**: With an MCP client (the laravel/mcp test client), a Pro member's token calls `search_pages` with filters and gets published pages only; `get_section` returns a clean HD image link and the structured data; a free member's token gets the "needs Pro" message.

**Acceptance Scenarios**:

1. **Given** an MCP app, **When** it connects to `/mcp`, **Then** it can register itself and start OAuth, the person logs in to UI Garage and sees an Allow screen naming the app.
2. **Given** a Pro member's token, **When** the agent calls `search_pages` with any of: words, page type, industry, style, colour, font, website, **Then** it gets up to 20 published pages (id, title, website, page type, URL on UI Garage, a small preview image link, section types).
3. **Given** `get_page` with a page id, **Then** it gets the page's sections in order (id, type, name, position) and a full-page image link (smaller than the master, per the PRD).
4. **Given** `get_section` with a section id, **Then** it gets a clean HD image link (expires after 24 hours), the section's layout tree, copy and design tokens, and the page and website it belongs to.
5. **Given** `get_style_guide` with a website, **Then** it gets that site's DESIGN.md text, or "No style guide yet" if none is built.
6. **Given** a free or lapsed account's token, **When** any tool is called, **Then** the answer is one text message saying MCP needs Pro, with the pricing link, and no data.
7. **Given** anything unpublished or in review, **Then** no tool ever returns it.
8. **Given** `/mcp-setup` (page, Pro view), **Then** it shows the server address with Copy, steps for Claude, Claude Code, Cursor and other apps, the tools list, and the connected apps with "Disconnect". Disconnecting revokes that app's tokens at once.
9. **Given** a person over 120 calls a minute, **Then** further calls get a "slow down" error until the minute passes.

---

### User Story 5 - Clean downloads for Pro (Priority: P3)

Pro members' section and full-page downloads have no "Found on UI Garage" footer and use the full HD image.

**Why this priority**: Promised on the pricing page, but small.

**Independent Test**: A Pro member downloads a section: the file has no footer and the master's resolution. A free account's file keeps the footer.

**Acceptance Scenarios**:

1. **Given** a Pro member, **When** they download a section or a full page, **Then** the file has no footer and is full resolution.
2. **Given** a free account or visitor, **Then** downloads stay as today (footer on).

---

### Edge Cases

- Webhook arrives before or after the person lands on the welcome page: the welcome page polls briefly and then says "Your payment went through. Pro turns on in a moment" with a refresh link.
- Webhook delivered twice: Cashier handles events idempotently; no double rows.
- Person is staff and also subscribes: still Pro; Billing shows the subscription.
- Person deletes their account while subscribed: the subscription is cancelled at once in Stripe (no refund), then the account is deleted with its collections.
- Collection names: 1 to 60 characters, unique per person (case-insensitive). At most 200 collections and 5,000 items per person.
- Saving the same item to the same collection twice does nothing.
- A section's page is unpublished: the saved section is hidden in collections until it is published again.
- MCP token used after Pro ends: tools answer "needs Pro"; the connection stays so it works again after renewing.
- MCP app asks for a page id that does not exist or is unpublished: "Not found" text, never an error trace.
- Stripe keys missing locally: Pricing still renders; buy buttons show "Billing is not set up" for staff and are hidden for others; nothing crashes.

## Requirements *(mandatory)*

### Functional Requirements

**Pro check and billing (US1)**

- **FR-001**: `User::isPro()` MUST answer yes for Admins, Editors, and anyone with a Pro subscription that is active, on its grace period after cancelling, or past due within Stripe's retry window. It stays the only Pro check.
- **FR-002**: The system MUST offer two prices: Pro monthly ($10) and Pro yearly ($50), configured by Stripe price ids in config, not in code.
- **FR-003**: `/pricing` MUST be public, server-rendered, indexable, with a monthly/yearly switch (yearly selected by default), Free vs Pro plans and a FAQ, matching the mockup.
- **FR-004**: Starting Pro MUST require a verified account and MUST go through Stripe Checkout. An account that is already Pro is redirected to Billing.
- **FR-005**: Account > Billing MUST show the four states in the mockup (free, active, cancelling, payment failed) and open the Stripe Customer Portal for every change.
- **FR-006**: Stripe webhooks MUST be signature-checked, processed by Cashier and keep the subscription status current. Failures are logged with context and no secrets.
- **FR-007**: `/pro/welcome` MUST confirm Pro and link to MCP setup, a style guide and saving.
- **FR-008**: The top bar MUST show a Pro badge for Pro members and a Pricing link for everyone else.
- **FR-009**: Billing routes and the pricing buy buttons sit behind the `pro-billing` release flag; `/pricing` itself is public once the flag is on, 404 before.

**Style guide exports (US2)**

- **FR-010**: Style guide downloads and section style copy buttons MUST stay behind `pro` (already true) and now work for subscribed members through FR-001.
- **FR-011**: Non-Pro viewers MUST see the locked controls and the paywall popover from the mockup, linking to `/pricing` when `pro-billing` is on, or "Pro is coming soon" when it is off.

**Saves (US3)**

- **FR-012**: A Pro member MUST be able to create, rename and delete collections, and add and remove pages and sections, from the Save popover and from Saved.
- **FR-013**: Every collection read and write MUST be scoped to its owner; other people's ids answer 404.
- **FR-014**: Writes MUST validate through Form Requests (names 1 to 60 characters, unique per owner; item type page or section; item must be published).
- **FR-015**: Non-Pro accounts MUST get 403 from every save write; their existing collections are kept and shown as locked.
- **FR-016**: The page view MUST show which of the person's collections already hold each page and section (one query for the whole page, not one per section).
- **FR-017**: Saves sit behind the `saves` release flag (routes 404, Save buttons hidden, when off).

**MCP (US4)**

- **FR-018**: The system MUST serve an MCP server at `/mcp` (streamable HTTP) with OAuth 2.1 sign-in (Passport, dynamic client registration, PKCE) and an Allow screen in UI Garage's design.
- **FR-019**: The server MUST offer four read-only tools: `search_pages`, `get_page`, `get_section`, `get_style_guide`, with input schemas and plain descriptions, returning only published content.
- **FR-020**: Image links returned over MCP MUST be clean HD, signed, and expire after 24 hours.
- **FR-021**: Non-Pro tokens MUST get a "needs Pro" text answer from every tool and no data.
- **FR-022**: MCP calls MUST be rate limited to 120 a minute per person.
- **FR-023**: `/mcp-setup` MUST show setup steps for the 4 app groups, the tools, and connected apps with Disconnect (revokes tokens).
- **FR-024**: MCP (server, OAuth routes and setup page) sits behind the `mcp` release flag; tools check the flag for the token's owner.

**Clean downloads (US5)**

- **FR-025**: Pro section and full-page downloads MUST skip the footer and use the HD image; others keep today's behaviour. The clean file URL MUST never be sent to a non-Pro page (DESIGN.md section 9).

**All stories**

- **FR-026**: Every new page follows DESIGN.md and the approved mockup, in light and dark, at 320 to 1440 px, with loading, empty, error and full states.
- **FR-027**: Every new route has tests with its flag on and off, and Pro and non-Pro.

### Key Entities

- **Subscription** (Cashier): owner, Stripe ids, status, price (monthly or yearly), ends at. One active Pro subscription per person.
- **Collection**: owner, name, item count, last activity. Private to its owner.
- **Collection item**: collection, the saved thing (a page or a section), when it was saved. Unique per collection and thing.
- **OAuth client and tokens** (Passport): the MCP app a person allowed, its tokens, last used time.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A person goes from Pricing to "You have Pro" in under 2 minutes with a test card.
- **SC-002**: Pro turns on within 10 seconds of a successful payment in 99% of checkouts.
- **SC-003**: A Pro member connects Claude to UI Garage in under 3 minutes following the setup page, with no key to copy.
- **SC-004**: Saving a section takes one tap plus one tick, and the button reflects it instantly.
- **SC-005**: No non-Pro request ever receives a style guide file, a clean image link or MCP data (tested on every route and tool).
- **SC-006**: No collection or MCP connection is visible to anyone but its owner (tested).

## Assumptions

- Stripe test mode keys are added to `.env` locally by Philippe when billing is tested; CI uses no Stripe network calls (fakes and fixtures).
- The public domain for the MCP address comes from `APP_URL`.
- Cashier 16, Passport 13 and laravel/mcp 1.3 are already installed (spec 001) but not wired.
- Team plans, coupons, VAT, other currencies and refunds through the app are out of scope.
- Watermarks on the site itself stay off (spec 004); "clean" means downloads without the footer and HD resolution.
- One PR per user story, in this order: US1 billing, US2 style guide paywall, US3 saves, US4 MCP, US5 clean downloads.
