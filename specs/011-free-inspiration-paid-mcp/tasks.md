# Tasks: Free inspiration, paid MCP, built for search and AI answers

One PR per phase, merged before the next starts. Every task ships with its test.

## Phase 1: US1 open the free features (PR 1, `feature/open-free-features`)
- [x] T001 `PageDetailPresenter::copyPayload()` and `sections[].downloads`: structured data and clean Copy prompt image for everyone. Test: guest, member, Pro props.
- [x] T002 Public throttled route for the clean section image used by Copy prompt (60/min, 1,000/day per IP). Test: 200 for guest, 429 past limit, no master paths.
- [x] T003 `section-prompt.ts`: source line at the end. Vitest.
- [x] T004 `copy-prompt-button.tsx`: drop `PaywallPopover`; "Slow down" toast on 429. Vitest.
- [x] T005 Style guide: no blur, 4 downloads and style card copy buttons for everyone (`StyleGuidePreview`, `StyleGuideController`, `SectionStyle`, download route without `pro`). Test: guest download 200.
- [x] T006 Saves: `verified` instead of `pro` on writes; `SavedState` for all members; remove locked collection state; guest "Sign in to save". Test: member writes, guest redirect.
- [x] T007 Downloads: full-resolution master with footer for everyone (new "hd" size with footer); clean files stay MCP only. Test: file size and footer.
- [x] T008 Remove `PaywallPopover`/`ProLock` from page actions, style card, save popover. Test: no paywall on page view, style guide, saved, fonts.
- [x] T009 DESIGN.md section 9 and lessons updated. Lint, types, tests, PR, merge, Mac update.

## Phase 2: US2 new Pro (PR 2, `feature/mcp-only-pro`)
- [x] T010 `config/billing.php` amounts 8 and 39; `.env.example` note on new price ids.
- [x] T011 `pricing.tsx`: Free vs Pro (MCP + skill), yearly first with "$3.25 a month", comparison line, MCP FAQ. Mockup first. Vitest + SSR test.
- [x] T012 `ProGate` text with prices. Test.
- [x] T013 Welcome and billing pages reworded for MCP-only Pro. Test.

## Phase 3: US4 search (PR 3, `feature/seo-foundations`)
- [x] T014 `JsonLd` builder + `<JsonLd>` component on page, website, style guide, font, browse pages. Test: schema shape per page.
- [x] T015 Alt text helper used by every public image. Vitest. (done as `AltText::section()` for JSON-LD captions; card alt texts already name site and page)
- [x] T016 `/industries/{industry:slug}` and `/styles/{style:slug}` (reuse browse grid, intro from data, noindex under 3). Test: 404 empty, noindex, canonical.
- [x] T017 Sitemap: landing pages, image entries, lastmod, cache cleared on publish. Test. (image entries left out: images are in JSON-LD on each page)
- [x] T018 `PingIndexNowJob` on publish/unpublish (timeout 15, retry 2, `failed()` logs). Test with Http::fake.

## Phase 3b: US7 section type pages (PR 3b, `feature/section-type-pages`)
- [x] T029 `SectionTypeController` + `pages/sections/index.tsx` and `show.tsx` (grid, device switch, Copy prompt, 24 per page). Test: 404 at 0, noindex under 3, links to anchors.
- [x] T030 Sitemap + JSON-LD for section type pages. Test.

## Phase 4: US5 AI answers (PR 4, `feature/ai-search-visibility`)
- [x] T019 `/llms.txt` (built from data, cached). Test.
- [x] T020 Markdown twin `/sites/{website}/{page}.md` + `Link` canonical header. Test: content type, 404 unpublished.
- [x] T021 `robots.txt`: AI crawler allow list, private disallows, llms.txt line. Test.
- [x] T022 Visible TLDR summary on page view. Vitest. (already shown under the heading since PR #28)

## Phase 5: US6 cross-promotion (PR 5, `feature/cross-promo`)
- [ ] T023 Mockup of the cross-promo card (Hallmark, Emil Kowalski skills, review-animations). Wait for Philippe's OK.
- [ ] T024 `OutboundLinks` helper (UTM) + card on page view and style guide + footer line. Test.
- [ ] T025 Cromojo script in public layout (`CROMOJO_SITE_ID`, off for staff and tests). Test.

## Phase 6: US3 skill (PR 6, `feature/agent-skill`)
- [x] T026 `resources/skills/uigarage-design-research/` SKILL.md + tools reference.
- [x] T027 `GET /mcp-setup/skill` zip for Pro; download button on MCP setup. Test: Pro 200, free 403, tool names match server.
- [ ] T028 Try it in Claude Code against local MCP; note results in the PR. (needs a real OAuth sign-in: Philippe tries it on his Mac)
