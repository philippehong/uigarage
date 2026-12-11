<?php

/**
 * DescriptionWriter
 *
 * Asks Claude for the two-sentence TLDR of a website and of each of its
 * captured pages, and saves them into the description fields an editor
 * checks in review. One request per website, with the facts we store:
 * name, domain, industry, the site's own titles, page types and sections.
 *
 * Only empty fields are filled, so text an editor wrote is never replaced
 * (unless --force). If Claude fails, nothing changes and the built TLDR
 * from Summaries keeps showing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. write()    - one website: ask, check, save
 * 2. facts()    - the JSON facts we send
 * 3. schema()   - the JSON shape Claude must reply with
 * 4. clean()    - trim, reject empty or too long text
 * 5. SYSTEM     - the instructions
 * ---------------------------------------------------------
 *
 * @see App\Support\Summaries              - shows the description, or a built one
 * @see App\Jobs\WriteDescriptionsJob      - runs this after a capture
 * @see App\Console\Commands\DescriptionsWriteCommand - runs it by hand
 */

namespace App\Services\Descriptions;

use App\Enums\PageStatus;
use App\Exceptions\AnthropicApiException;
use App\Models\Page;
use App\Models\Section;
use App\Models\Website;
use App\Support\PageTitle;
use Illuminate\Database\Eloquent\Collection;

class DescriptionWriter
{
    // Longest text we accept. Two sentences fit; a rambling reply does not.
    public const MAX_LENGTH = 320;

    private const SYSTEM = <<<'TXT'
You write short descriptions for UI Garage, a library of real website designs.
For the website and for each page, write a TLDR of at most two sentences and 40 words.
Website: say what the company does and who it is for, then what UI Garage has of it.
Page: say what the page is for and what its design shows, using its sections.
Use the facts given, including the site's own titles. Add general knowledge only when you are sure of it.
Plain, neutral words. No marketing language, no superlatives, no quotes, no emoji.
TXT;

    public function __construct(private readonly DescriptionModel $model) {}

    // ──────────────────────────────────────────────
    // 1. write()
    // ──────────────────────────────────────────────
    // Returns what was saved, for the command's output. A website with
    // nothing left to describe costs no request.
    /**
     * @return array{website: bool, pages: int}
     *
     * @throws AnthropicApiException
     */
    public function write(Website $website, bool $force = false): array
    {
        $website->loadMissing('industry');
        $pages = $website->pages()
            ->whereIn('status', [PageStatus::InReview, PageStatus::Approved, PageStatus::Published])
            ->with(['pageType', 'sections.sectionType'])
            ->get();

        $needsWebsite = $force || blank($website->description);
        $todo = $pages->filter(fn (Page $page) => $force || blank($page->description));
        if (! $needsWebsite && $todo->isEmpty()) {
            return ['website' => false, 'pages' => 0];
        }

        $reply = $this->model->complete(self::SYSTEM, (string) json_encode($this->facts($website, $pages)), $this->schema());

        // Save only what passes the checks, and only for pages we asked about.
        $savedWebsite = false;
        if ($needsWebsite && ($text = $this->clean($reply['website'] ?? null)) !== null) {
            $website->forceFill(['description' => $text])->save();
            $savedWebsite = true;
        }

        $byId = $todo->keyBy('id');
        $savedPages = 0;
        foreach ((array) ($reply['pages'] ?? []) as $item) {
            $page = is_array($item) ? $byId->get((int) ($item['id'] ?? 0)) : null;
            $text = is_array($item) ? $this->clean($item['description'] ?? null) : null;
            if ($page instanceof Page && $text !== null) {
                $page->forceFill(['description' => $text])->save();
                $savedPages++;
            }
        }

        return ['website' => $savedWebsite, 'pages' => $savedPages];
    }

    // ──────────────────────────────────────────────
    // 2. facts()
    // ──────────────────────────────────────────────
    // Hidden sections are left out: the public page does not show them.
    /**
     * @param  Collection<int, Page>  $pages
     * @return array<string, mixed>
     */
    private function facts(Website $website, Collection $pages): array
    {
        return [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'industry' => $website->industry?->name,
                'page_count' => $pages->count(),
            ],
            'pages' => $pages->map(fn (Page $page) => [
                'id' => $page->id,
                'name' => PageTitle::display($page),
                'type' => $page->pageType?->name,
                'address' => $website->domain.($page->path && $page->path !== '/' ? $page->path : ''),
                'site_title' => $page->original_title,
                'sections' => $page->sections
                    ->filter(fn (Section $section) => ! $section->is_hidden)
                    ->map(fn (Section $section) => $section->sectionType->name)
                    ->values()->all(),
            ])->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 3. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'website' => ['type' => 'string'],
                'pages' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['id' => ['type' => 'integer'], 'description' => ['type' => 'string']],
                        'required' => ['id', 'description'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['website', 'pages'],
            'additionalProperties' => false,
        ];
    }

    // ──────────────────────────────────────────────
    // 4. clean()
    // ──────────────────────────────────────────────
    private function clean(mixed $text): ?string
    {
        if (! is_string($text)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        return $text === '' || mb_strlen($text) > self::MAX_LENGTH ? null : $text;
    }
}
