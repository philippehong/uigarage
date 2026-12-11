<?php

/**
 * CreatesPublicPages
 *
 * Test helpers for the public site (spec 002): a publicly visible page
 * with fake tiles and a card, and published sections on it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. publishedPage()    - page of a published website, with images
 * 2. publishedSection() - a published section on a page
 * 3. fakeImages()       - the pages.images value for one desktop capture
 * ---------------------------------------------------------
 */

namespace Tests\Concerns;

use App\Models\Page;
use App\Models\Section;
use App\Models\Website;

trait CreatesPublicPages
{
    // ──────────────────────────────────────────────
    // 1. publishedPage()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $attributes */
    protected function publishedPage(array $attributes = [], ?Website $website = null): Page
    {
        $website ??= Website::factory()->published()->create();
        $page = Page::factory()->published()->for($website)->create($attributes);
        $page->forceFill(['images' => $this->fakeImages($page)])->save();

        return $page;
    }

    // ──────────────────────────────────────────────
    // 2. publishedSection()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $attributes */
    protected function publishedSection(Page $page, array $attributes = []): Section
    {
        return Section::factory()->published()->for($page)->create($attributes);
    }

    // ──────────────────────────────────────────────
    // 3. fakeImages()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    protected function fakeImages(Page $page): array
    {
        $base = "sites/{$page->website_id}/pages/{$page->id}";

        return [
            'desktop' => [
                'width' => 1440,
                'height' => 4000,
                'tiles' => [
                    ['path' => "{$base}/tiles/desktop-0.avif", 'top' => 0, 'height' => 3000],
                    ['path' => "{$base}/tiles/desktop-1.avif", 'top' => 3000, 'height' => 1000],
                ],
                'card' => "{$base}/card.avif",
            ],
        ];
    }
}
