# Feature Specification: Free inspiration, paid MCP, built for search and AI answers

**Feature Branch**: `feature/free-inspiration-paid-mcp` (spec), then one branch per user story

**Created**: 2026-12-12

**Status**: Draft, waiting for Philippe's review

**Input**: Philippe (2026-12-12), after comparing UI Garage with Refero: "I think what I want to do is to build as much traffic to the website as possible. The inspiration will be free to browse. Our strategy is to drive people to our other products. So our only paying thing is the MCP and skills. Our USP will be pricing. We want to focus on SEO and being visible to AI search. Also easy to copy to Prompt so copy to AI." Then: "ok with 1 to 4" (Copy prompt, style guide downloads, saves, HD downloads all free), "$8 per month or $39 per year", "yes" to this spec, "once the spec is good, let's build it".

## Context

Spec 009 put four things behind Pro: MCP, style guide exports, saves and clean downloads. Spec PR #79 put Copy prompt behind Pro too. That made sense for a paid library. It does not fit the new goal.

The new goal is traffic. UI Garage is a free front door to Philippe's other products: Cromojo (analytics and CRO software) and Raw Studio (design agency). Money from UI Garage itself comes only from people who plug it into their AI agent.

Refero (the closest competitor, checked 2026-12-12) shows about 3% of its library for free, gives its DESIGN.md style files away, and charges about $120 a year for Pro with MCP. So UI Garage wins on two things it can control:

1. **Everything a person can see is free.** No blur, no locks, no "Pro" badges on the site.
2. **The agent plan is cheap.** $8 a month or $39 a year, said in plain numbers.

Traffic then comes from Google and from AI answers (ChatGPT, Claude, Perplexity, Google AI Overviews). Every published page must be easy to find, easy to quote and easy to link to.

## Clarifications

### Session 2026-12-12

Decided by Philippe:

- Q: What is free? → A: All browsing, Copy prompt (with a clean image), style guide pages and all 4 downloads, saves and collections, HD image downloads.
- Q: What is paid? → A: MCP and skills only.
- Q: Price? → A: $8 a month or $39 a year.

Recommended defaults (Claude, 2026-12-12). Each is easy to change before code starts:

- Q: Does Copy prompt need an account? → A: No. Guests can copy, so the button works from the first visit. It is throttled per IP to stop bulk scraping.
- Q: Do saves need an account? → A: Yes, a free verified account. That is how we collect emails for Cromojo and Raw Studio. Limits stay as spec 009 set them (200 collections, 5,000 items).
- Q: What does a free HD download look like? → A: The master's full resolution (2x), with the small "Found on UI Garage" footer kept. The credit is a free backlink when people share the image. MCP keeps getting clean images with no footer.
- Q: Does the Copy prompt image have the footer? → A: No. It is pasted into an AI chat, where the footer only adds noise. Instead the prompt text ends with a source line: "Source: UI Garage, {page URL}".
- Q: What is "skills"? → A: One agent skill, "UI Garage design research": a SKILL.md that tells Claude Code, Cursor or Codex to look up real examples on UI Garage over MCP before building UI, and how to use the 4 tools. Pro members download it from MCP setup. It is a text file, so it can be shared, but it only works with the paid MCP. That is the real lock.
- Q: Plan name? → A: Keep "Pro" in the code and on the site, sold as "Pro: UI Garage in your AI agent". No rename of tables, routes or flags.
- Q: What happens to collections of people who had Pro? → A: Nothing to migrate. Billing was still behind the staff-only `pro-billing` flag, so there are no paying members yet. The "locked collection" state from spec 009 is removed.
- Q: New Stripe prices? → A: Yes. Philippe creates two new prices in Stripe ($8 monthly, $39 yearly) and sets `STRIPE_PRICE_PRO_MONTHLY` and `STRIPE_PRICE_PRO_YEARLY`. Display amounts in `config/billing.php` change to 8 and 39.
- Q: Do we name competitors on the pricing page? → A: No names. One line: "Most design libraries charge $100+ a year for MCP. UI Garage Pro is $39."
- Q: Which landing pages do we add for SEO? → A: Clean URLs for one filter at a time, as decided on 2026-12-10: page type (exists), industry, style, font (exists), and section type (US7, Philippe 2026-12-12). Combinations stay query strings with noindex.
- Q: How do we push people to Cromojo and Raw Studio? → A: One quiet card on page views and style guides ("Is your page converting? Test it with Cromojo" and "Want a page like this? Raw Studio designs it"), a "Made by Raw Studio" line in the footer, and UTM tags on every link so Cromojo shows which pages send visitors.
- Q: Do we track this? → A: Yes. The Cromojo tracking script goes on UI Garage's public pages, so we measure traffic, Copy prompt clicks and outbound clicks in our own product.

Answered by Philippe (2026-12-12):

- Q: Section type landing pages ("Best hero section examples")? → A: Yes, for every section type (US7).
- Q: Nudge guests to sign up after a few Copy prompt clicks? → A: No nudge. An account is needed only to save. Guests who press Save get "Sign in to save".

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Open every free feature (Priority: P1)

A visitor uses everything on the site without paying: Copy prompt, style guides and their downloads, HD downloads, and (with a free account) saves.

**Why this priority**: The whole plan rests on the site being free. Every lock left behind costs traffic and shares.

**Independent Test**: As a guest, copy a section's prompt and image, open a style guide with nothing blurred and download DESIGN.md. As a free member, save a section to a new collection. No paywall popover shows anywhere except MCP.

**Acceptance Scenarios**:

1. **Given** a guest on a page view, **When** they press Copy prompt, **Then** the Markdown prompt with structured data and the source line is copied, and the toast offers "Copy image" with the clean image.
2. **Given** a guest on a style guide, **When** the page loads, **Then** every block is readable and the 4 downloads work.
3. **Given** a guest on a section style card, **When** they press a copy button, **Then** the CSS or Tailwind text is copied.
4. **Given** a free member, **When** they press Save, **Then** the Save popover works as it did for Pro. A guest gets "Sign in to save" instead.
5. **Given** anyone, **When** they download a section or full page, **Then** they get the master's full resolution with the footer credit.
6. **Given** a guest sending 60+ Copy prompt image requests a minute, **When** the limit is hit, **Then** they get a friendly "Slow down" toast, and the server answers 429.

---

### User Story 2 - New Pro: $8 or $39, MCP only (Priority: P1)

The pricing page sells one thing: UI Garage in your AI agent.

**Why this priority**: Price is the USP. It must be the first thing people see on /pricing.

**Independent Test**: /pricing shows Free (everything on the site) and Pro (MCP and skill) at $8/mo and $39/yr. Checkout uses the new price ids. The top bar shows "Pro" only for members who have it, and "Pricing" for others.

**Acceptance Scenarios**:

1. **Given** a visitor, **When** they open /pricing, **Then** they see the yearly price first ($39/yr, "$3.25 a month"), the monthly switch ($8/mo), the one-line comparison and a FAQ about MCP.
2. **Given** a free member on MCP setup, **When** the page loads, **Then** they see what Pro adds and a "Get Pro" button. No other page shows a Pro lock.
3. **Given** a free member's MCP token, **When** a tool is called, **Then** it answers with the "needs UI Garage Pro" sentence, now naming $8/mo or $39/yr.

---

### User Story 3 - The UI Garage skill for agents (Priority: P2)

A Pro member installs one skill so their agent looks up real examples before it builds UI.

**Why this priority**: Philippe sells "MCP and skills". The skill makes the MCP useful without the person knowing which tool to call.

**Independent Test**: A Pro member downloads `uigarage-design-research.zip` from MCP setup. In Claude Code with the MCP connected, asking "build a pricing section for my SaaS" makes the agent call `search_pages` first.

**Acceptance Scenarios**:

1. **Given** a Pro member on MCP setup, **When** they press "Download skill", **Then** they get a zip with SKILL.md and install steps for Claude Code, Cursor and Codex.
2. **Given** a free member, **When** they open MCP setup, **Then** the skill is described but the download needs Pro (403 on the direct URL).

---

### User Story 4 - Found on Google (Priority: P1)

Every published page, website, style guide, font and landing page is easy for Google to read, rank and show with an image.

**Why this priority**: Search is the main traffic source in the plan.

**Independent Test**: The Rich Results Test passes for a page view. `sitemap.xml` lists every indexable URL with images. Industry and style landing pages exist with unique titles and text.

**Acceptance Scenarios**:

1. **Given** a page view, **When** it renders on the server, **Then** it has JSON-LD (WebPage, BreadcrumbList, ImageObject per device), a unique title and description, alt text on every image, and a 1200x630 social image.
2. **Given** an industry (e.g. Fintech), **When** someone opens `/industries/fintech`, **Then** they see its pages with a short written intro, and the page is indexable when it holds 3 or more published pages (noindex below that).
3. **Given** a style (e.g. Minimal), **When** someone opens `/styles/minimal`, **Then** the same rules apply.
4. **Given** a new page is published, **When** publishing finishes, **Then** its URL is sent to IndexNow (Bing, Yandex) and the sitemap cache is cleared.
5. **Given** `sitemap.xml`, **When** it is read, **Then** it holds image entries for each page's card image and a lastmod date.

---

### User Story 5 - Quoted by AI answers (Priority: P1)

ChatGPT, Claude, Perplexity and Google AI Overviews can read UI Garage and cite it when someone asks for examples.

**Why this priority**: Philippe asked for AI search visibility by name. It is also the cheapest traffic to win early, while few galleries do it.

**Independent Test**: `/llms.txt` lists the main hubs. Every page view has a Markdown twin (`/sites/{website}/{page}.md`). `robots.txt` allows the main AI crawlers. A copied prompt ends with the source link.

**Acceptance Scenarios**:

1. **Given** an AI crawler, **When** it reads `/llms.txt`, **Then** it finds what UI Garage is, the hub URLs (page types, industries, styles, fonts) and how to cite a page.
2. **Given** a page view, **When** `/sites/{website}/{page}.md` is requested, **Then** it returns plain Markdown: page title, site, industry, styles, fonts, colours, and one line per section (type, name, short description), with links back to the HTML page and its anchors.
3. **Given** `robots.txt`, **When** it is read, **Then** GPTBot, OAI-SearchBot, ClaudeBot, Claude-SearchBot, PerplexityBot and Google-Extended are allowed on public pages and blocked from /admin, /saved, /settings and /downloads.
4. **Given** a page view, **When** it renders, **Then** it shows a short visible summary (from the existing TLDR description) near the top, so answer engines have a sentence to quote.

---

### User Story 6 - Send visitors to Cromojo and Raw Studio (Priority: P2)

UI Garage visitors discover Philippe's other products at the right moment, and we can measure it.

**Why this priority**: It is the reason UI Garage is free.

**Independent Test**: A page view shows one cross-promo card; its links carry UTM tags; the Cromojo script records the click.

**Acceptance Scenarios**:

1. **Given** a page view or style guide, **When** it renders, **Then** one card shows below the section list: Cromojo ("Is your page converting? Test it with Cromojo") or Raw Studio ("Want a page like this? Raw Studio designs it"), alternating by page id so both get traffic.
2. **Given** any link to Cromojo or Raw Studio, **When** it is clicked, **Then** it carries `utm_source=uigarage&utm_medium=referral&utm_campaign={card|footer}&utm_content={page type}`.
3. **Given** the public layout, **When** it renders in production, **Then** the Cromojo tracking script loads (site id from `.env`, off when empty, off for staff).

---

### User Story 7 - Section type examples pages (Priority: P1)

Someone searching "pricing table examples" lands on a UI Garage page listing pricing tables from many sites.

**Why this priority**: Section names are what designers and AI answers search for. Philippe asked for one page per section type (2026-12-12).

**Independent Test**: `/sections/pricing-table` lists pricing table crops from published pages, each linking to `/sites/{website}/{page}#{section}`. It has a unique title ("Pricing table examples from real websites"), an intro, JSON-LD and a sitemap entry.

**Acceptance Scenarios**:

1. **Given** a section type with 3+ published sections, **When** someone opens `/sections/{type}`, **Then** they see a grid of section images (one device at a time, desktop first), each card naming the site and linking to the page anchor.
2. **Given** a section type with 1 or 2 published sections, **When** it opens, **Then** it renders with `noindex, follow`. With 0, it answers 404.
3. **Given** a section card, **When** someone presses Copy prompt on it, **Then** it works as on the page view.
4. **Given** `/sections`, **When** it opens, **Then** it lists every section type with a count and one preview image, grouped by parent type.
5. **Given** industry or style filters as query strings, **When** applied, **Then** results narrow and the page is noindex with a canonical to the plain URL.

This is a browse page only. Sections still have no page of their own: the card always opens the page view at the anchor (decision 2026-12-10 stands).

### Edge Cases

- Guest presses Copy prompt on a section without structured data (old captures): the prompt still copies with the image and title; no error.
- A style guide download is requested for a website with no guide yet: 404 as today.
- A saved section's page is unpublished: hidden in the collection, as in spec 009.
- Industry or style with no published pages: 404, not an empty page.
- Two filters at once (`/industries/fintech?style=minimal`): renders, `noindex, follow`, canonical to the single-filter URL.
- Markdown twin for an unpublished page: 404, same as the HTML page.
- IndexNow key missing or IndexNow down: logged as a warning, publishing never fails because of it.
- Cromojo site id missing locally: no script, nothing breaks.
- Someone shares the skill zip: it does nothing without a Pro MCP token. Accepted.

## Requirements *(mandatory)*

### Functional Requirements

**Free features (US1)**

- **FR-001**: Copy prompt MUST work for guests and members. `PageDetailPresenter::copyPayload()` MUST send structured data and the clean image link to everyone.
- **FR-002**: The clean section image route used by Copy prompt MUST be public, throttled (60 a minute per IP, 1,000 a day per IP), and MUST NOT expose master or full-page files.
- **FR-003**: The copied prompt MUST end with "Source: UI Garage, {absolute page URL}#{section anchor}".
- **FR-004**: Style guide pages MUST show every block to everyone. All 4 downloads and the section style card copy buttons MUST work for guests.
- **FR-005**: Saves MUST work for every verified member. Guests see "Sign in to save". Locked collections are removed.
- **FR-006**: Section and full-page downloads MUST be the master's full resolution with the footer for everyone. Clean files stay for MCP only.
- **FR-007**: `PaywallPopover` and `ProLock` MUST only remain on MCP surfaces. Every other use is removed, with tests that no paywall renders on page views, style guides, saved and fonts.
- **FR-008**: The `saves` and `style-guides` flags keep their current rollout. This spec changes who may use a feature once it is released, not when it is released.

**New Pro (US2)**

- **FR-009**: `config/billing.php` display amounts MUST be 8 (monthly) and 39 (yearly). Stripe price ids stay in `.env`.
- **FR-010**: `/pricing` MUST show Free (list of everything free) and Pro (MCP, the skill, clean images over MCP), yearly first with the per-month figure, the comparison line, and an MCP FAQ.
- **FR-011**: `User::isPro()` stays the only Pro check. After this spec it gates only MCP tools, the skill download and MCP clean image links.
- **FR-012**: `ProGate`'s refusal text MUST name the new prices and link /pricing.

**Skill (US3)**

- **FR-013**: The repo MUST hold the skill source in `resources/skills/uigarage-design-research/` (SKILL.md plus a short reference of the 4 tools).
- **FR-014**: `GET /mcp-setup/skill` MUST stream the zip for Pro members (auth, pro, flag:mcp) and answer 403 to others.
- **FR-015**: A test MUST check that the tool names in SKILL.md match the tools the MCP server registers.

**Search (US4)**

- **FR-016**: Page views, website pages, style guides, font pages and landing pages MUST render JSON-LD on the server: WebPage or CollectionPage, BreadcrumbList, and ImageObject for card and device images.
- **FR-017**: Every public image MUST have alt text built from data ("{Website} {page type} page on desktop", "{Section name} section from {Website}").
- **FR-018**: The system MUST add `/industries/{industry:slug}` and `/styles/{style:slug}` landing pages reusing the page browse grid, with an intro written from data, indexable at 3+ published pages.
- **FR-019**: `sitemap.xml` MUST include the new landing pages, image entries and lastmod. It stays cached for 1 hour and is cleared on publish.
- **FR-020**: Publishing or unpublishing a page MUST ping IndexNow with its URL in a queued job (timeout 15 s, 2 retries, warning on failure). Key from `.env`, off when empty.

**AI answers (US5)**

- **FR-021**: The system MUST serve `/llms.txt` (Markdown, built from data, cached 1 hour).
- **FR-022**: Each published page MUST have a Markdown twin at `/sites/{website}/{page}.md` with `Content-Type: text/markdown` and a canonical `Link` header to the HTML page.
- **FR-023**: `robots.txt` MUST allow the listed AI crawlers on public paths and disallow private paths, and point to the sitemap and llms.txt.
- **FR-024**: Page views MUST show the TLDR summary as visible text near the heading (not only in meta tags).

**Cross-promotion (US6)**

- **FR-025**: The system MUST render one cross-promo card per page view and style guide, alternating Cromojo and Raw Studio by page id, with UTM tags built in one helper.
- **FR-026**: The public footer MUST carry "Made by Raw Studio" and a Cromojo link, both with UTM tags.
- **FR-027**: The Cromojo tracking script MUST load on public pages when `CROMOJO_SITE_ID` is set, never for staff, never in tests.

**Section type pages (US7)**

- **FR-030**: The system MUST add `/sections` (all types, grouped, with counts) and `/sections/{sectionType:slug}` (grid of published sections, 24 per page, desktop first with a device switch), reusing the existing card and Copy prompt components.
- **FR-031**: Section type pages MUST be indexable at 3+ published sections, noindex at 1 or 2, 404 at 0, and MUST appear in the sitemap and llms.txt.
- **FR-032**: Each card MUST link to the page view anchor; no per-section URL is added.

**All stories**

- **FR-028**: Every changed page follows DESIGN.md, in light and dark, at 320 to 1440 px. The cross-promo card gets a mockup first, using Philippe's design skills (Hallmark, then the Emil Kowalski skills, then review-animations).
- **FR-029**: Every new route has tests (guest, member, Pro, flag on and off where a flag applies).

### Key Entities

No new tables. Changes are to who may use existing features, plus new routes that read existing data (pages, websites, industries, styles, fonts, style guides).

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A first-time guest copies a section prompt in one click, with no sign-in.
- **SC-002**: No page outside MCP setup shows a paywall or a lock (tested).
- **SC-003**: 100% of indexable public pages have a unique title, description, canonical, JSON-LD and alt text (tested on a seeded site).
- **SC-004**: `/llms.txt`, `robots.txt`, `sitemap.xml` and Markdown twins all answer 200 with the right content type (tested).
- **SC-005**: Within 60 days of launch, Search Console shows impressions on at least 50% of published page URLs. (Measured after launch, not in CI.)
- **SC-006**: Cromojo shows outbound clicks from UI Garage to Cromojo and Raw Studio, split by card and footer.

## Assumptions

- No paying members exist yet, so nothing needs migrating.
- Philippe creates the two new Stripe prices and an IndexNow key, and sets `CROMOJO_SITE_ID`, before launch.
- Cromojo's tracking script and its outbound click tracking already exist.
- The existing TLDR descriptions (PR #28) and page meta (PR #45) are good enough to build summaries, alt text and llms.txt from.
- One PR per user story, in this order: US1, US2, US4, US7, US5, US6, US3. US7 comes before US5 so llms.txt can list the section type pages. The skill comes last because it needs real MCP use to write well.
