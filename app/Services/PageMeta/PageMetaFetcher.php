<?php

/**
 * PageMetaFetcher
 *
 * Reads a page's head tags from the live site without a browser, for pages
 * captured before the station sent meta (spec 006 backfill). Stores the
 * same columns as the station writer and fills a missing page type from
 * the rules.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fetch() - run the script, store the tags, guess a missing type
 * ---------------------------------------------------------
 *
 * @see resources/node/fetch-meta.mjs
 * @see App\Console\Commands\PagesFetchMetaCommand
 * @see App\Services\Station\StationResultWriter::writeMeta() - the station path
 */

namespace App\Services\PageMeta;

use App\Models\Page;
use App\Models\PageType;
use App\Support\PageTypeGuesser;
use Illuminate\Support\Facades\Log;

class PageMetaFetcher
{
    // ──────────────────────────────────────────────
    // 1. fetch()
    // ──────────────────────────────────────────────
    // Returns false when the site could not be read. The page keeps what
    // it had, and meta_checked_at stays empty so a later run tries again.
    public function fetch(Page $page): bool
    {
        $result = NodeScript::run((string) config('uigarage.publishing.meta_script'), ['url' => $page->url]);

        if (($result['ok'] ?? false) !== true || ! is_array($result['meta'] ?? null)) {
            Log::info('Page meta not readable', ['page_id' => $page->id, 'message' => $result['message'] ?? null]);

            return false;
        }

        $meta = $result['meta'];
        $text = fn (string $key): ?string => is_string($meta[$key] ?? null) && trim($meta[$key]) !== ''
            ? mb_substr(trim($meta[$key]), 0, 500)
            : null;
        $image = is_string($meta['og_image'] ?? null) ? trim($meta['og_image']) : '';

        $page->meta_description = $text('description');
        $page->og_title = $text('og_title');
        $page->og_description = $text('og_description');
        // Same rule as the station path: a web address that fits its column.
        $page->og_image_url = $image !== '' && strlen($image) <= 2048 && preg_match('#^https?://#i', $image) === 1
            ? $image
            : null;
        $page->original_title ??= $text('title');
        $page->meta_checked_at = now();

        // Only a page with no type gets one: an editor's choice always stays.
        if ($page->page_type_id === null) {
            $slug = PageTypeGuesser::guess($page->path, $page->original_title, $page->og_title, $text('h1'));
            $page->page_type_id = $slug === null ? null : PageType::where('slug', $slug)->value('id');
        }

        $page->save();

        return true;
    }
}
