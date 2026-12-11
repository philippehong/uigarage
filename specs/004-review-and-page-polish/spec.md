# Spec 004: Review and page polish

**Status**: Implemented
**Input**: Owner feedback after trying spec 002 and 003 on real sites (GitHub, Stripe).

A small spec for ten feedback items. Each one is listed with what was
built and where. No plan or tasks file: the items are independent and
small.

## Admin review

1. **Approve a whole website.** "Approve whole website (n)" on the review
   screen and "Approve all" on the Websites list. Every page in review that
   has a page type is approved; pages without one are skipped and named in
   the notification. The website needs its main industry first.
   `PageReviewService::approveWebsite()`, `ReviewPage`, `WebsitesTable`.
2. **Reject one section, with a reason.** The old "Hide this section"
   toggle is now "Reject this section" with a required reason. A rejected
   section is hidden (never published) and keeps the reason in
   `sections.rejection_reason`. Un-rejecting clears it.
   `php artisan review:lessons` writes `storage/app/review-lessons.md`:
   every rejection with its reason, and every section type the editor
   corrected (AI guess -> editor choice, with counts). This file is the
   input for improving the station's rules and the AI tagger prompt.

## Images

3. **Watermark only on take-away images.** Images shown on the site (page
   tiles, cards, thumbnails) carry no mark. The `large` section image, used
   by Copy to AI and download, gets a dark footer bar below the picture
   with "Found on UI Garage". The design itself is never covered.
   Run `php artisan pages:rebuild-images` after deploying: it now rebuilds
   section images too.
6. **No corner badge.** Removed with the watermark.

## Public page view

4. **Outlines on hover only.** Border, label and Copy to AI fade in on
   hover or keyboard focus (opacity, 150ms), and stay while the section is
   the `#anchor` target.
5. **Sidebar buttons always visible.** The list's grid column is
   `minmax(0,1fr)`, so long descriptions truncate instead of pushing the
   row wider than the panel. Copy to AI is icon-only there.
7. **Titled categories.** Page type, Industry, Style and Colors each show
   under their own title (`page.facets`).
8. **Style belongs to the website.** Website styles are editable from any
   page of the site, up to 6. A section without its own styles uses the
   website's in the Copy to AI JSON. 24 styles added (Modern, Tech, Clean,
   Dark mode, Vintage, Y2K...), 43 in total.
9. **Device icons.** Monitor, Tablet and Smartphone icons in the tabs.
10. **Previous and next page.** Arrow links named by the page title, among
    the website's public pages in capture order (`page.siblings`).

## Tests

`WebsiteApprovalAndRejectionTest`, `PageViewTest` (facets, siblings,
website styles), `RebuildPageImagesCommandTest` (section images),
`PageImageBuilderTest` (no mark on tiles), `page.test.tsx`,
`copy-to-ai-button.test.tsx`.
