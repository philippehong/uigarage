# Implementation Plan: Review and page view feedback, round 1

**Branch**: `feature/review-feedback-round-1` | **Spec**: [spec.md](spec.md)

## Technical context

Laravel 13, Filament 5, Inertia 3 + React 19, Tailwind 4, sharp (resources/node/publish-images.mjs). Tests: PHPUnit, Vitest.

## Constitution check

- Nothing publishes without review: approve-all goes through `PageReviewService::approve()`, which only queues `PublishPageJob`. Pass.
- Masters never public: watermark change only affects the 1x public WebP. Pass.
- Tests for every behaviour change: listed in tasks. Pass.

## Design

1. **Data**: migration adds `rejection_reason` (string, nullable), `rejection_note` (text, nullable), `rejected_by` (fk users, nullable), `rejected_at` (timestamp, nullable) to `sections`. Enum `App\Enums\SectionRejectionReason`. Visibility: `Section::scopePubliclyVisible()`, `Page::visibleSections()` and the publish job add `rejected_at is null`.
2. **Review**: `PageReviewService::approveWebsite(Website, User): ApproveWebsiteResult` loops pages in review, checks page type and industry, calls `approve()`. Filament action `ApproveWebsiteAction` used in `EditWebsite` header and `WebsitesTable` row. Section repeater gets `rejection_reason` select and `rejection_note`. `saveSection()` stores them.
3. **Lessons**: `ReviewLessonsCommand` (`review:lessons`) builds markdown from rejected sections and `ai_suggestions.section_type_id`.
4. **Styles**: extend `TaxonomySeeder::STYLES`. Presenter merges website + section styles into the payload and tags.
5. **Images**: `publish-images.mjs` gains a per-output `badge` flag (default true to keep the contract); builders pass `pattern:false, badge:false`. `pages:rebuild-images` also rebuilds section images. `toPng()` draws the footer strip.
6. **Page view**: `Outline` hidden until hover/focus/active (opacity + border transition); shared `hoveredSlug` between list and canvas; sidebar grid fix (`minmax(0,1fr)`, `min-w-0`, `overflow-x-hidden`); `Header` tag groups; device icons (lucide Monitor, Tablet, Smartphone); `PageNav` from `page.previous` / `page.next` props.
