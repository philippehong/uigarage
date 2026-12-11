<?php

/**
 * PageReviewService
 *
 * Everything an editor does on the review screen: save edits (keeping the
 * AI's original values for accuracy stats), approve and reject.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. formState()      - the page as form data for the review screen
 * 2. saveEdits()      - page, website and section edits in one transaction
 * 3. saveSection()    - one section, with AI values kept on first change
 * 4. approve()        - in_review -> approved, then publishing starts
 * 5. reject()         - in_review -> rejected, with a reason
 * 6. approveWebsite() - approve every ready page of a website at once
 * 7. saveRejection()  - a section's rejection reason, note, who and when
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Pages\ReviewPage - the screen
 * @see App\Jobs\PublishPageJob                        - runs after approve
 */

namespace App\Services\Review;

use App\Enums\KeywordStatus;
use App\Enums\PageStatus;
use App\Enums\SectionRejectionReason;
use App\Exceptions\InvalidPageTransitionException;
use App\Jobs\PublishPageJob;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PageReviewService
{
    // ──────────────────────────────────────────────
    // 1. formState()
    // ──────────────────────────────────────────────
    // Keywords shown to the editor are the approved ones plus the pending
    // suggestions, so they can keep or drop each one in a single field.
    /** @return array<string, mixed> */
    public function formState(Page $page): array
    {
        $page->loadMissing(['website.styles', 'sections.styles', 'sections.keywords']);

        return [
            'page_type_id' => $page->page_type_id,
            'description' => $page->description,
            'website' => [
                'industry_id' => $page->website->industry_id,
                'secondary_industry_id' => $page->website->secondary_industry_id,
                'styles' => $page->website->styles->pluck('id')->all(),
                'description' => $page->website->description,
            ],
            'sections' => $page->sections->map(fn (Section $section) => [
                'id' => $section->id,
                'section_type_id' => $section->section_type_id,
                'title' => $section->title,
                'description' => $section->description,
                'styles' => $section->styles->pluck('id')->all(),
                'keywords' => $this->keywordNames($section),
                'is_hidden' => $section->is_hidden,
                'rejection_reason' => $section->rejection_reason?->value,
                'rejection_note' => $section->rejection_note,
            ])->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. saveEdits()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $data the review form state */
    public function saveEdits(Page $page, array $data, bool $includeWebsite, ?User $reviewer = null): void
    {
        DB::transaction(function () use ($page, $data, $includeWebsite, $reviewer) {
            $page->page_type_id = $data['page_type_id'] ?? $page->page_type_id;
            $page->description = $data['description'] ?? null;
            $page->save();

            // Website fields are only edited from the first page of a site
            // (spec FR-022), so later pages cannot silently change them.
            if ($includeWebsite && isset($data['website']) && is_array($data['website'])) {
                $website = $page->website;
                $website->fill([
                    'industry_id' => $data['website']['industry_id'] ?? null,
                    'secondary_industry_id' => $data['website']['secondary_industry_id'] ?? null,
                    'description' => $data['website']['description'] ?? null,
                ])->save();
                // No cap: a site can be Modern, Tech and Retro at once, and
                // its styles apply to every page and section (spec 004, US3).
                $website->styles()->sync((array) ($data['website']['styles'] ?? []));
            }

            $sections = $page->sections()->with(['styles', 'keywords'])->get()->keyBy('id');

            foreach ((array) ($data['sections'] ?? []) as $sectionData) {
                $section = $sections->get((int) ($sectionData['id'] ?? 0));

                // An id from another page is ignored: the form can only edit
                // this page's sections.
                if ($section !== null) {
                    $this->saveSection($section, (array) $sectionData, $reviewer);
                }
            }
        });
    }

    // ──────────────────────────────────────────────
    // 3. saveSection()
    // ──────────────────────────────────────────────
    // The first time an editor changes an AI field, the AI value is copied
    // into ai_suggestions. Later edits leave that copy alone, so it always
    // holds what the model said, which is what accuracy stats need.
    /** @param array<string, mixed> $data */
    private function saveSection(Section $section, array $data, ?User $reviewer): void
    {
        $suggestions = $section->ai_suggestions ?? [];

        $remember = function (string $field, mixed $before, mixed $after) use (&$suggestions): void {
            if ($before != $after && ! array_key_exists($field, $suggestions)) {
                $suggestions[$field] = $before;
            }
        };

        $newStyles = collect((array) ($data['styles'] ?? []))->map(fn ($id) => (int) $id)->sort()->values()->all();
        $oldStyles = $section->styles->pluck('id')->sort()->values()->all();
        $newKeywords = collect((array) ($data['keywords'] ?? []))->map(fn ($name) => Str::lower(trim((string) $name)))->filter()->unique()->sort()->values()->all();
        $oldKeywords = collect($this->keywordNames($section))->sort()->values()->all();

        $remember('section_type_id', $section->section_type_id, (int) ($data['section_type_id'] ?? $section->section_type_id));
        $remember('title', $section->title, $data['title'] ?? null);
        $remember('description', $section->description, $data['description'] ?? null);
        $remember('styles', $oldStyles, $newStyles);
        $remember('keywords', $oldKeywords, $newKeywords);

        $section->fill([
            'section_type_id' => (int) ($data['section_type_id'] ?? $section->section_type_id),
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
            'ai_suggestions' => $suggestions === [] ? null : $suggestions,
            'pending_keywords' => null,
        ])->save();

        $this->saveRejection($section, $data, $reviewer);

        $section->styles()->sync(array_slice($newStyles, 0, 3));

        // An editor is trusted: a keyword they keep or type becomes an
        // approved keyword.
        $keywordIds = collect($newKeywords)->map(fn (string $name) => Keyword::query()->firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name, 'status' => KeywordStatus::Approved],
        ))->each(function (Keyword $keyword) {
            if ($keyword->status !== KeywordStatus::Approved) {
                $keyword->update(['status' => KeywordStatus::Approved]);
            }
        })->pluck('id')->all();

        $section->keywords()->sync($keywordIds);
    }

    // ──────────────────────────────────────────────
    // 4. approve()
    // ──────────────────────────────────────────────
    // Approve does not publish. It hands over to PublishPageJob, which only
    // publishes once every public image exists (constitution VI).
    public function approve(Page $page, User $reviewer): void
    {
        $this->ensureInReview($page);

        $page->status = PageStatus::Approved;
        $page->reviewed_by = $reviewer->id;
        $page->reviewed_at = now();
        $page->rejection_reason = null;
        $page->save();

        PublishPageJob::dispatch($page->id);
    }

    // ──────────────────────────────────────────────
    // 5. reject()
    // ──────────────────────────────────────────────
    public function reject(Page $page, User $reviewer, string $reason): void
    {
        $this->ensureInReview($page);

        if (trim($reason) === '') {
            throw new InvalidPageTransitionException('A rejection needs a reason.');
        }

        $page->status = PageStatus::Rejected;
        $page->reviewed_by = $reviewer->id;
        $page->reviewed_at = now();
        $page->rejection_reason = trim($reason);
        $page->save();
    }

    // ──────────────────────────────────────────────
    // 6. approveWebsite()
    // ──────────────────────────────────────────────
    // One click for a whole site (spec 004, US1). Each page goes through
    // approve(), so the single-page rules hold. A page that is not ready
    // is skipped and named, never half-approved.
    public function approveWebsite(Website $website, User $reviewer): ApproveWebsiteResult
    {
        $pages = $website->pages()->where('status', PageStatus::InReview)->orderBy('id')->get();

        if ($website->industry_id === null) {
            return new ApproveWebsiteResult(
                approved: [],
                skipped: $pages->mapWithKeys(fn (Page $page) => [$page->id => 'The website has no industry yet.'])->all(),
                missingIndustry: true,
            );
        }

        $approved = [];
        $skipped = [];

        foreach ($pages as $page) {
            if ($page->page_type_id === null) {
                $skipped[$page->id] = 'No page type.';

                continue;
            }

            $this->approve($page, $reviewer);
            $approved[] = $page->id;
        }

        return new ApproveWebsiteResult(approved: $approved, skipped: $skipped, missingIndustry: false);
    }

    // ──────────────────────────────────────────────
    // 7. saveRejection()
    // ──────────────────────────────────────────────
    // A rejection keeps who and when, so the lessons report can be trusted.
    // Re-saving the same reason keeps the first time. Clearing the reason
    // makes the section publishable again.
    /** @param array<string, mixed> $data */
    private function saveRejection(Section $section, array $data, ?User $reviewer): void
    {
        $reason = SectionRejectionReason::tryFrom((string) ($data['rejection_reason'] ?? ''));
        $note = trim((string) ($data['rejection_note'] ?? '')) ?: null;

        if ($reason === null) {
            $section->forceFill(['rejection_reason' => null, 'rejection_note' => null, 'rejected_by' => null, 'rejected_at' => null])->save();

            return;
        }

        if ($reason === SectionRejectionReason::Other && $note === null) {
            throw new InvalidPageTransitionException('Add a note when the reason is "Other".');
        }

        $isNew = $section->rejection_reason !== $reason;

        $section->forceFill([
            'rejection_reason' => $reason,
            'rejection_note' => $note,
            'rejected_by' => $isNew ? $reviewer?->id : ($section->rejected_by ?? $reviewer?->id),
            'rejected_at' => $isNew ? now() : ($section->rejected_at ?? now()),
        ])->save();
    }

    private function ensureInReview(Page $page): void
    {
        if ($page->status !== PageStatus::InReview) {
            throw new InvalidPageTransitionException("Only pages in review can be approved or rejected. This page is {$page->status->label()}.");
        }
    }

    /** @return list<string> */
    private function keywordNames(Section $section): array
    {
        return array_values(array_unique([
            ...$section->keywords->pluck('name')->all(),
            ...($section->pending_keywords ?? []),
        ]));
    }
}
