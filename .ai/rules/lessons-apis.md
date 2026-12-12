<!-- rule-meta
description: Lessons learned for Capture, Anthropic, OpenAI, MCP and external APIs. Check this file first when debugging.
alwaysApply: true
-->

# Lessons Learned: Capture, Anthropic, OpenAI, MCP and external APIs

> **PURPOSE:** This is a living knowledge base. Every solved bug, gotcha, or workaround in this domain gets logged here so we never re-solve the same issue. Check this file FIRST when debugging.

---

## How to Use

Before debugging, search this file for keywords from the error message or symptom.
After fixing, add a new entry using the format below.

### Entry Format

### [Short descriptive title]
- **Problem:** [Exact error message or symptom — be specific]
- **Root Cause:** [Why it happened]
- **Fix:** [What was changed]
- **Files Affected:** [File paths]
- **Date:** [YYYY-MM-DD]

---

## Entries

### Station master shows an empty frame where a product video should be
- **Problem:** GitHub's "Product walkthrough" section was captured as a blank white frame on every device. In Playwright's Chromium the `<video>` had `readyState` 0 and `error.code` 4 (`MEDIA_ERR_SRC_NOT_SUPPORTED`).
- **Root Cause:** The Chromium that Playwright downloads has no H.264 or AAC decoder (licensing), and most product videos are H.264 MP4. The video also had `preload="metadata"`, no poster and no autoplay under reduced motion, so even a playable video drew nothing until it loaded. Content that only paints while on screen was a second, separate cause of blank boxes in one-pass full-page screenshots.
- **Fix:** `launchBrowser()` starts Google Chrome (`channel: 'chrome'`) and falls back to Playwright Chromium with a log line. Masters are taken one screen at a time (`captureTiles()`), and on each screen a video with no frame yet gets `preload = 'auto'` and `load()`, with up to 3 s to reach `loadeddata`. `browser_version` now names the channel.
- **Rule:** Capture with Google Chrome, not the bundled Chromium, whenever the page may have video. When a box is blank, check the `<video>` `readyState` and `error` before changing scroll or timing code.
- **Files Affected:** `station/lib/browser.mjs`, `station/lib/tiles.mjs`, `station/capture.mjs`, `station/lib/browser.test.mjs`, `station/lib/tiles.test.mjs`
- **Date:** 2026-12-11

### A capture splits the page at the wrong height, through text
- **Problem:** Section lines cut through headings or cards because the DOM boxes stop short of the blank band between two sections.
- **Root Cause:** Element boxes rarely line up with the visual gap. Margins and padding sit outside or inside them unevenly.
- **Fix:** Each device master is read as a row profile, and the shared line moves to the edge or middle of the blank band (`snapToWhitespace()`). With no band, the DOM line stays.
- **Rule:** Never cut at a raw DOM edge. Snap every cut into whitespace, and leave it alone when there is no whitespace.
- **Files Affected:** `station/lib/snap.mjs`, `station/capture.mjs`
- **Date:** 2026-12-10

### Two sections show the same pixels (overlapping boxes)
- **Problem:** A card pulled into the hero appeared in two sections, and the cut editor drew one label over the other section's text.
- **Root Cause:** The station kept partly overlapping boxes as they were.
- **Fix:** A partial overlap is cut once, in the blank band nearest its middle. `sections:fix-overlaps` fixes older pages in review and skips devices cut by hand.
- **Rule:** Sections must never overlap. Fix old data with a command that skips hand-cut devices, never by recapturing.
- **Files Affected:** `station/lib/sections.mjs`, `station/lib/snap.mjs`, `app/Services/Review/OverlapFixer.php`, `app/Console/Commands/SectionsFixOverlapsCommand.php`
- **Date:** 2026-12-11

### One section split in two, or a tiny title strip on its own
- **Problem:** A pricing table and the pricing cards under it came out as two sections. A 60 px title ("Explore pricing for all products") became a section by itself.
- **Root Cause:** The page's own wrappers split one visual section, and short title blocks were kept as blocks.
- **Fix:** Neighbouring sections of the same type are joined. A block under 120 px joins the block below it, or the block above when it sits right above the footer. Nothing is ever joined into the footer.
- **Rule:** Judge sections by what a designer sees, not by the DOM tree. After any change to grouping, look at a contact sheet of real pages.
- **Files Affected:** `station/lib/sections.mjs`, `station/lib/sections.test.mjs`
- **Date:** 2026-12-10

### A section that only wraps other sections
- **Problem:** One big section covered several smaller ones on the same page (Stripe, GitHub Partners).
- **Root Cause:** A wrapper element was big enough to count as a block, and so were the blocks inside it.
- **Fix:** `dropWrappers()` removes a block that holds 2 or more blocks covering 80% of it. `sections:drop-wrappers` cleans old pages and skips hand-edited ones.
- **Rule:** A block that contains other blocks is a container, not a section.
- **Files Affected:** `station/lib/sections.mjs`, `app/Services/Review/WrapperFixer.php`, `app/Console/Commands/SectionsDropWrappersCommand.php`
- **Date:** 2026-12-11

### Every page of a site has 1 section (Notion, Framer)
- **Problem:** All Notion pages, and Framer's Pricing and Enterprise pages, came out as one section (or two).
- **Root Cause:** The page content sat inside an element with `display: contents`. It has no box of its own, so `findBlocks()` saw one child where the page really had many.
- **Fix:** `findBlocks()` looks through `display: contents` elements to their children (`layoutChildren()`).
- **Rule:** When a whole site has 1 section per page, check the computed `display` of the wrappers first. Test DOM-reading code in real Chromium, not with fake objects.
- **Files Affected:** `station/lib/measure.mjs`, `station/lib/find-blocks.test.mjs`
- **Date:** 2026-12-11

### The site header disappears from every screenshot (Vercel)
- **Problem:** Vercel's navbar was missing on all 24 pages.
- **Root Cause:** `dismissOverlays()` matched cookie words in the element's `textContent`. That includes `<script>` text, and Vercel's header had a script that mentions cookies, so the header was hidden as a banner.
- **Fix:** A site header (`header`, `nav`, banner role, or anything holding a nav) is never hidden by the text check, and the text check reads `innerText`.
- **Rule:** Never decide what to hide from `textContent`. Never hide headers or navigation as overlays. After a capture, check the top of the first master for the navbar.
- **Files Affected:** `station/lib/measure.mjs`, `station/lib/dismiss-overlays.test.mjs`
- **Date:** 2026-12-11

### Videos drawn at half size with blank space around them (Figma)
- **Problem:** Figma's product panels showed a small video in the top-left of a big blank frame. It looked like an animation caught too early.
- **Root Cause:** The station shoots at 2x (`deviceScaleFactor: 2`). Headless Google Chrome draws video frames on their own layer, and that layer ignores the emulated 2x. Playwright's Chromium does not have the bug, so replays there looked fine.
- **Fix:** `launchBrowser()` passes `--force-device-scale-factor=2` (the capture density). Measured on figma.com/design-explore: 76% of the video box blank before, 2% after.
- **Rule:** Reproduce capture bugs with the real `capture.mjs` (same browser, same flags), not a hand-made Playwright script. Measure blank areas in numbers before and after.
- **Files Affected:** `station/lib/browser.mjs`, `station/capture.mjs`, `station/lib/browser.test.mjs`
- **Date:** 2026-12-11

### Tall pages lose their bottom
- **Problem:** Stripe Payments ended inside the pricing table, and review showed the page as complete.
- **Root Cause:** Pages were cut at 16,000 CSS px, and only desktop cuts were flagged.
- **Fix:** Masters are shot in tiles, so the limit is now 40,000 px, and review warns when any device was cut.
- **Rule:** A cut must always be visible in review, on every device.
- **Files Affected:** `station/lib/page-height.mjs`, `station/capture.mjs`, `app/Filament/Resources/Pages/Schemas/PageReviewForm.php`
- **Date:** 2026-12-11

### No site ever had a blog post, and menus were half read
- **Problem:** Sites had /blog but never a single article. Framer missed /mcp, /agents and other menu pages.
- **Root Cause:** Pages came only from the main menu, and menus link to listings, not posts. Discovery also started on the first queued page (Framer's /enterprise, with a smaller menu) instead of the home page.
- **Fix:** `findDetailPages()` opens each blog, customer and changelog listing and adds one article, checked to open first. Discovery always starts on the home page (`homeUrlFor()`).
- **Rule:** Explore from the home page. Every site should have one article per listing type. Check a picked URL opens before capturing it.
- **Files Affected:** `station/lib/details.mjs`, `station/lib/urls.mjs`, `station/capture.mjs`
- **Date:** 2026-12-12

### A page answers 404 without a final slash (Framer)
- **Problem:** `framer.com/blog/harness-2` failed with HTTP 404, while the site linked to it.
- **Root Cause:** Framer serves blog posts only at the slashed address (`/blog/harness-2/`) and never redirects. `cleanPageUrl()` drops final slashes.
- **Fix:** `openPage()` and the article check retry a 404 once with the slash (`withTrailingSlash()`).
- **Rule:** When a linked page 404s, compare the address the browser followed with the one we stored before calling it broken.
- **Files Affected:** `station/capture.mjs`, `station/lib/urls.mjs`
- **Date:** 2026-12-12

### An endless list makes a huge, mostly empty screenshot (Framer gallery)
- **Problem:** framer.com/community/gallery came out 22,800 px tall: 8 rows of cards, then dark empty space, no navbar and no footer.
- **Root Cause:** The gallery loads more cards while you scroll and removes the ones you passed. Taking the tiles scrolled it, so the page grew by screens; the station measured again and chased it, shooting rows the browser had already removed.
- **Fix:** If the page grew by more than two screens during the first tiles pass (`isEndless()`), `shootMaster()` keeps that first pass, shot at the height the page had when it opened (5,291 px, all cards and the navbar).
- **Rule:** A page that keeps growing is an endless list: capture its first screenful of content, never chase it. Check a capture's height against the live page's first height when a master is much taller than expected.
- **Files Affected:** `station/lib/page-height.mjs`, `station/capture.mjs`, `station/lib/page-height.test.mjs`
- **Date:** 2026-12-12

### A navbar with no nav tags hides the site's menu pages (Raycast)
- **Problem:** raycast.com captured 10 pages but none of its menu pages (Store, Pro, AI, iOS, Windows, Teams).
- **Root Cause:** Its navbar is plain `<div>`s, with no `<header>`, `<nav>` or `role="navigation"`. `collectNavLinks()` found nothing, so page choice fell back to name patterns, which only know pricing, blog and the like.
- **Fix:** When no nav tags match, `collectNavLinks()` reads the visible links in the top 120px of the page (footer excluded). `SKIP_PATTERN` now also skips sign-in paths at any depth (`/users/sign_in`) and file downloads (`/download/mac`), which sit in the same bar.
- **Rule:** In-page functions passed to `page.evaluate` must not use constants from the module: they run in the browser and fail with "is not defined" (jsdom tests do not catch it). Replay page choice on the live site after any discovery change.
- **Files Affected:** `station/lib/measure.mjs`, `station/lib/urls.mjs`, and their tests
- **Date:** 2026-12-12

### The hero repeats the navbar (a box at the top of a bigger box)
- **Problem:** On 13 of 25 pages in review (39 screenshots), the hero section started at y 0 and showed the navbar again. Raycast's home page is one example.
- **Root Cause:** A navbar that floats over the hero image sits inside the hero's element, so both boxes start at the top. The overlap rule only cut *partial* overlaps (the lower box starting inside the upper one), and boxes inside each other were left alone on purpose.
- **Fix:** `trimTopNested()` in `station/lib/snap.mjs` runs before snapping: when a box starts within 8 px of a bigger one and ends at least 40 px before it, the bigger box starts where the smaller one ends. `sections:fix-overlaps` counts and fixes this case too, skipping devices cut by hand.
- **Rule:** Two sections must never show the same pixels, including a box nested at the top of another. When checking a capture, compare the first two boxes' y values on every device.
- **Files Affected:** `station/lib/snap.mjs`, `station/capture.mjs`, `resources/node/fix-overlaps.mjs`, `app/Services/Review/OverlapFixer.php`
- **Date:** 2026-12-12

### Strips between sections that belong to no section (lost content)
- **Problem:** On 11 of 25 pages in review, 57 strips sat between sections with no section. 15 had content: Raycast's "Introducing Raycast MCP" button under the hero, the top of a hero background under the navbar, changelog version labels, and a company card under a story on phones.
- **Root Cause:** Section boxes come from DOM elements. Content outside every block's element (a button after the hero element, a label between entries, a sidebar that moves under the article on phones) belongs to no box. Snapping only closes gaps that hold a blank band within 160 px of the line.
- **Fix:** `fillGaps()` in `station/lib/snap.mjs` runs after snapping: a strip of up to 400 px with content splits at its widest blank band, the part above joining the section above and the part below joining the section below. With no band it joins the section above, except under a navbar (never grows), where it joins the section below. The last strip joins the last section. Blank strips and taller strips (a block not found on that device) stay. `sections:fix-overlaps` does the same for pages in review, and its dry run now checks the pixels too.
- **Rule:** Every visible pixel row of a master must belong to a section. When checking a capture, look at the space between sections, not only the boxes.
- **Files Affected:** `station/lib/snap.mjs`, `station/capture.mjs`, `resources/node/fix-overlaps.mjs`, `app/Services/Review/OverlapFixer.php`
- **Date:** 2026-12-12

### One stuck page held a whole website for over an hour (Loom)
- **Problem:** loom.com captured 12 pages in 7 minutes, then waited on its 13th (/sdk) for over an hour at 0% CPU. When the run's 110 minute limit ran out, every page would have been reported failed, the 12 good ones too.
- **Root Cause:** Some Playwright calls (page.evaluate) have no timeout of their own, so a page whose scripts never settle waits for ever. Opened again on its own, /sdk loaded and shot in 5 seconds: the hang depends on the moment, not the page.
- **Fix:** Each page now has a 6 minute budget (`withTimeLimit()` in `station/lib/time-limit.mjs`). Past it, the browser is closed and relaunched, only that page fails with `timeout`, and the run goes on.
- **Rule:** No single page may block a website. Any new step that can wait must sit inside the page budget, and a long-running station shows its progress: check a run that takes far longer than its page count suggests.
- **Files Affected:** `station/lib/time-limit.mjs`, `station/capture.mjs`
- **Date:** 2026-12-12

### The layout data for "Copy prompt" read wrong words and colours (Cal.com hero)
- **Problem:** The Cal.com hero headline came out as "Where people Intro call 30m 10:00 PM 10:00 PM Booked ... find SYD the time to meet". The "NEW" pill and a white button were listed as filled CTAs, four icon links were typed as text, shadows were cut mid-colour, and colours stayed as `oklch(...)`.
- **Root Cause:** `innerText` counts text faded to `opacity: 0` (animation steps) and screen-reader-only text. A photo and widgets set inside the `<h1>` (aria-hidden inline boxes) were read as words. Colours were only converted from `rgb()`, and shadows were cut at 120 characters.
- **Fix:** `extractSection()` reads visible text only (`visibleText()`), lists headline chips apart in `inline` with the word they follow, reads small links with no visible text as `icon-link`, paints any CSS colour on a 1px canvas to get hex, and drops empty shadow layers instead of cutting the string. `pickCopy()` keeps a button above the headline as `badge`, judges "filled" against the section background, and keeps the subhead out of `body`.
- **Rule:** Never take section words from `innerText` or `textContent`. Test DOM readers in real Chromium with the shapes that broke (`structure.test.mjs`). After a change, read one real section's prompt end to end.
- **Files Affected:** `station/lib/structure.mjs`, `station/lib/layout.mjs`, `station/lib/structure.test.mjs`, `station/lib/layout.test.mjs`
- **Date:** 2026-12-12
