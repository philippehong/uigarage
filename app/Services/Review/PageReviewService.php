<?php

/**
 * PageReviewService
 *
 * Everything an editor does on the review screen: save edits (keeping the
 * AI's original values for accuracy stats), reject single sections with
 * a reason, approve and reject pages, approve a whole website,
 * unpublish a page, and send a page back for a new screenshot.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. formState()      - the page as form data for the review screen
 * 2. saveEdits()      - page, website and section edits in one transaction
 * 3. saveSection()    - one section, with AI values kept on first change
 * 4. approve()        - in_review -> approved, then publishing starts
 * 5. reject()         - in_review -> rejected, with a reason
 * 6. approveWebsite() - approve every ready page of a website at once
 * 7. unpublish()      - published -> in_review, off the public site, style guide rebuilt
 * 8. retake()         - back to the station for a new screenshot
 * 9. findNewPages()   - queue a website to capture the menu pages it lacks
 * 10. rejectSection() / restoreSection() - one section, saved at once
 * 10b. logRetype() / editor() - type and reject fixes go to the fix log (spec 008)
 * 11. nextInReview()  - the page "Approve and next" and "Next page" open
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Pages\ReviewPage - the screen
 * @see App\Jobs\PublishPageJob                        - runs after approve
 */

namespace App\Services\Review;

use App\Enums\KeywordStatus;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Jobs\BuildStyleGuideJob;
use App\Jobs\PublishPageJob;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use App\Models\User;
use App\Models\Website;
use App\Services\Learning\ReviewFixLog;
use App\Services\PublicSite\PublicUrlsChanged;
use App\Support\PageTitle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PageReviewService
{
    // A website mixes several styles (Modern + Tech + Retro), so it gets
    // more than a section does.
    public const MAX_WEBSITE_STYLES = 6;

    private readonly ReviewFixLog $fixLog;

    // Optional so older tests can still call `new PageReviewService`.
    public function __construct(?ReviewFixLog $fixLog = null)
    {
        $this->fixLog = $fixLog ?? new ReviewFixLog;
    }

    // ──────────────────────────────────────────────
    // 1. formState()
    // ──────────────────────────────────────────────
    // Sections only carry what the review screen edits (spec 007): type,
    // name and the reject state.
    /** @return array<string, mixed> */
    public function formState(Page $page): array
    {
        $page->loadMissing(['website.styles', 'sections']);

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
                'is_hidden' => $section->is_hidden,
                'rejection_reason' => $section->rejection_reason,
            ])->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. saveEdits()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $data the review form state */
    public function saveEdits(Page $page, array $data, bool $includeWebsite): void
    {
        // The server enforces what the form shows: a page still capturing
        // has nothing an editor should change yet.
        if (! $page->status->tagsAreEditable()) {
            throw new InvalidPageTransitionException("This page cannot be edited while it is {$page->status->label()}.");
        }

        // On a live page, which sections show is fixed by its images.
        $lockSections = $page->status->sectionsAreLocked();

        DB::transaction(function () use ($page, $data, $includeWebsite, $lockSections) {
            $page->page_type_id = $data['page_type_id'] ?? $page->page_type_id;
            $page->description = $data['description'] ?? null;
            // An empty name goes back to the default ("GitHub Pricing").
            $page->load(['website', 'pageType']);
            $page->title = filled($data['title'] ?? null) ? trim((string) $data['title']) : PageTitle::for($page);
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
                $website->styles()->sync(array_slice((array) ($data['website']['styles'] ?? []), 0, self::MAX_WEBSITE_STYLES));
            }

            $sections = $page->sections()->with(['styles', 'keywords'])->get()->keyBy('id');

            foreach ((array) ($data['sections'] ?? []) as $sectionData) {
                $section = $sections->get((int) ($sectionData['id'] ?? 0));

                // An id from another page is ignored: the form can only edit
                // this page's sections.
                if ($section !== null) {
                    $this->saveSection($section, (array) $sectionData, $lockSections);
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
    private function saveSection(Section $section, array $data, bool $lockVisibility = false): void
    {
        // Keep the current reject state on a live page, whatever was sent.
        if ($lockVisibility) {
            $data['is_hidden'] = $section->is_hidden;
            $data['rejection_reason'] = $section->rejection_reason;
        }

        $suggestions = $section->ai_suggestions ?? [];

        $remember = function (string $field, mixed $before, mixed $after) use (&$suggestions): void {
            if ($before != $after && ! array_key_exists($field, $suggestions)) {
                $suggestions[$field] = $before;
            }
        };

        // The review screen no longer shows section styles, keywords or
        // descriptions (spec 007): style belongs to the website and keywords
        // come from capture. A field missing from the form is left as it is,
        // so saving never wipes them.
        $sends = fn (string $field): bool => array_key_exists($field, $data);

        $newStyles = collect((array) ($data['styles'] ?? []))->map(fn ($id) => (int) $id)->sort()->values()->all();
        $oldStyles = $section->styles->pluck('id')->sort()->values()->all();
        $newKeywords = collect((array) ($data['keywords'] ?? []))->map(fn ($name) => Str::lower(trim((string) $name)))->filter()->unique()->sort()->values()->all();
        $oldKeywords = collect($this->keywordNames($section))->sort()->values()->all();

        $remember('section_type_id', $section->section_type_id, (int) ($data['section_type_id'] ?? $section->section_type_id));
        $remember('title', $section->title, $data['title'] ?? null);
        if ($sends('description')) {
            $remember('description', $section->description, $data['description']);
        }
        if ($sends('styles')) {
            $remember('styles', $oldStyles, $newStyles);
        }
        if ($sends('keywords')) {
            $remember('keywords', $oldKeywords, $newKeywords);
        }

        // A rejected section is hidden and keeps the editor's reason, which
        // `review:lessons` turns into lessons for the tagger. Un-rejecting
        // clears the reason, so it never teaches the wrong thing.
        $isRejected = (bool) ($data['is_hidden'] ?? $section->is_hidden);
        $reason = trim((string) ($data['rejection_reason'] ?? $section->rejection_reason ?? ''));

        // A type change is a fix to learn from (spec 008): logged with the
        // block's context, and marked so the AI check leaves it alone.
        $newTypeId = (int) ($data['section_type_id'] ?? $section->section_type_id);
        if ($newTypeId !== $section->section_type_id) {
            $this->logRetype($section, $newTypeId);
            $section->type_source = Section::TYPE_FROM_EDITOR;
        }

        $section->fill([
            'section_type_id' => $newTypeId,
            'title' => $data['title'] ?? null,
            'description' => $sends('description') ? $data['description'] : $section->description,
            'is_hidden' => $isRejected,
            'rejection_reason' => $isRejected && $reason !== '' ? $reason : null,
            'ai_suggestions' => $suggestions === [] ? null : $suggestions,
        ])->save();

        if ($sends('styles')) {
            $section->styles()->sync(array_slice($newStyles, 0, 3));
        }

        if (! $sends('keywords')) {
            return;
        }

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
        $section->update(['pending_keywords' => null]);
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
    // Approves every page of the website that is in review and ready: the
    // website needs its main industry, and each page its page type, the
    // same two fields the review form requires. Pages that are not ready
    // are skipped and returned, so the editor knows what is left.
    /** @return array{approved: int, skipped: list<string>} */
    public function approveWebsite(Website $website, User $reviewer): array
    {
        if ($website->industry_id === null) {
            throw new InvalidPageTransitionException('Set the website\'s main industry first (on any of its pages).');
        }

        $approved = 0;
        $skipped = [];

        $pages = $website->pages()->where('status', PageStatus::InReview)->orderBy('id')->get();

        foreach ($pages as $page) {
            if ($page->page_type_id === null) {
                $skipped[] = $page->path;

                continue;
            }

            $this->approve($page, $reviewer);
            $approved++;
        }

        return ['approved' => $approved, 'skipped' => $skipped];
    }

    // ──────────────────────────────────────────────
    // 7. unpublish()
    // ──────────────────────────────────────────────
    // Takes a published page off the public site and puts it back in
    // review, so the editor can fix it and approve it again. Images are
    // kept: the next publish simply rebuilds them. The website stays
    // published; with no visible page left, its public page is a 404.
    public function unpublish(Page $page): void
    {
        if ($page->status !== PageStatus::Published) {
            throw new InvalidPageTransitionException("Only published pages can be unpublished. This page is {$page->status->label()}.");
        }

        DB::transaction(function () use ($page) {
            $page->sections()->update(['published_at' => null]);

            $page->status = PageStatus::InReview;
            $page->published_at = null;
            $page->save();
        });

        // The style guide must stop showing this page's styles (spec 006).
        BuildStyleGuideJob::dispatch($page->website_id);

        // The sitemap drops it, and search engines re-crawl it (spec 011).
        app(PublicUrlsChanged::class)->forPage($page);
    }

    // ──────────────────────────────────────────────
    // 8. retake()
    // ──────────────────────────────────────────────
    // Sends the page back to the station for a new screenshot, for a
    // section that came out wrong (a video still loading, a cookie
    // banner). The station captures the whole page again and its result
    // replaces every section, so review edits on this page are lost.
    // The editor's reason is kept on the page and shown on the review
    // screen after the new capture.
    // The section that asked for the retake is un-rejected first:
    // otherwise CaptureLessons would tell the station to skip its heading.
    public function retake(Page $page, ?int $sectionId = null, ?string $reason = null): void
    {
        if (! in_array($page->status, [PageStatus::InReview, PageStatus::Rejected], true)) {
            throw new InvalidPageTransitionException("Only pages in review or rejected can be captured again. This page is {$page->status->label()}.");
        }

        $website = $page->website;
        if ($website->status === WebsiteStatus::Capturing) {
            throw new InvalidPageTransitionException("The station is capturing {$website->name} right now. Try again when it finishes.");
        }

        DB::transaction(function () use ($page, $website, $sectionId, $reason) {
            if ($sectionId !== null) {
                $page->sections()->whereKey($sectionId)->update(['is_hidden' => false, 'rejection_reason' => null]);
            }

            $page->status = PageStatus::Queued;
            // Kept on the page: the sections are replaced by the new capture.
            $page->retake_reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            $page->failed_step = null;
            $page->failure_reason = null;
            $page->failure_message = null;
            $page->save();

            // The station claims websites, not pages. Only this page is
            // queued, so NextWebsiteController sends it alone.
            $website->status = WebsiteStatus::Queued;
            $website->save();
        });
    }

    // ──────────────────────────────────────────────
    // 9. findNewPages()
    // ──────────────────────────────────────────────
    // A website captured before the station read the main navigation
    // (or one whose menu changed) has pages we never took. This queues
    // it once: the station reads the menu, skips every page we already
    // have, and captures the rest. Pages in review are left untouched.
    public function findNewPages(Website $website): void
    {
        if (in_array($website->status, [WebsiteStatus::Queued, WebsiteStatus::Capturing], true)) {
            throw new InvalidPageTransitionException("{$website->name} is already waiting for the station.");
        }

        $website->find_new_pages = true;
        $website->status = WebsiteStatus::Queued;
        $website->save();
    }

    // ──────────────────────────────────────────────
    // 10. rejectSection() / restoreSection()
    // ──────────────────────────────────────────────
    // One button per section (spec 007) replaces the old toggle, so the
    // change is saved at once instead of waiting for Save. On a live page
    // the visible sections are fixed by its images, so it is refused.
    public function rejectSection(Page $page, int $sectionId, string $reason): Section
    {
        if (trim($reason) === '') {
            throw new InvalidPageTransitionException('Rejecting a section needs a reason.');
        }

        return $this->setSectionRejection($page, $sectionId, trim($reason));
    }

    public function restoreSection(Page $page, int $sectionId): Section
    {
        return $this->setSectionRejection($page, $sectionId, null);
    }

    private function setSectionRejection(Page $page, int $sectionId, ?string $reason): Section
    {
        if (! $page->status->tagsAreEditable() || $page->status->sectionsAreLocked()) {
            throw new InvalidPageTransitionException("Sections cannot be rejected or restored while the page is {$page->status->label()}. Unpublish it first.");
        }

        /** @var Section $section */
        $section = $page->sections()->findOrFail($sectionId);
        $wasHidden = $section->is_hidden;
        $section->update(['is_hidden' => $reason !== null, 'rejection_reason' => $reason]);

        // Logged after the update, so a rejection's context holds its reason.
        if ($wasHidden !== $section->is_hidden) {
            $this->fixLog->record($page, $this->editor(), $reason !== null ? SectionCutEdit::REJECT : SectionCutEdit::RESTORE, $section);
        }

        return $section;
    }

    // ──────────────────────────────────────────────
    // 10b. logRetype() / editor()
    // ──────────────────────────────────────────────
    // Logged before the save, so the context still describes the block as
    // the station typed it.
    private function logRetype(Section $section, int $newTypeId): void
    {
        $slugs = SectionType::query()->whereKey([$section->section_type_id, $newTypeId])->pluck('slug', 'id');

        $this->fixLog->record(
            $section->page,
            $this->editor(),
            SectionCutEdit::RETYPE,
            $section,
            typeBefore: $slugs[$section->section_type_id] ?? null,
            typeAfter: $slugs[$newTypeId] ?? null,
        );
    }

    // The signed-in editor, when there is one (none in a console command).
    private function editor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    // ──────────────────────────────────────────────
    // 11. nextInReview()
    // ──────────────────────────────────────────────
    // The queue order of the review list: oldest submitted first. The next
    // page comes after this one in that order, wrapping to the start, so
    // "Next page" walks the whole queue. Null when nothing else is waiting.
    public function nextInReview(Page $current): ?Page
    {
        $queue = Page::query()->inReview()->whereKeyNot($current->id)->orderBy('submitted_at')->orderBy('id');

        $after = (clone $queue)->where(function ($query) use ($current) {
            $query->where('submitted_at', '>', $current->submitted_at)
                ->orWhere(fn ($same) => $same->where('submitted_at', $current->submitted_at)->where('id', '>', $current->id));
        })->first();

        return $after ?? $queue->first();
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
