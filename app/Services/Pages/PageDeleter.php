<?php

/**
 * PageDeleter
 *
 * Deletes a page for good from the admin: the page row, its sections and
 * captures (the database cascades those), its screenshots and every image
 * built from them. Used for pages that should never have been captured,
 * like a login or a legal page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. delete()      - remove the rows, then the files, then refresh the site
 * 2. masterPaths() - the HD screenshots on the private masters disk
 * ---------------------------------------------------------
 *
 * Used by: App\Filament\Resources\Pages\Pages\ReviewPage (header action),
 *          App\Filament\Resources\Pages\Tables\PagesTable,
 *          App\Filament\Resources\Websites\RelationManagers\PagesRelationManager
 *
 * @see App\Services\Publishing\PageImageBuilder    - writes sites/{w}/pages/{p}/
 * @see App\Services\Publishing\SectionImageBuilder - writes .../sections/
 * @see App\Services\PageMeta\OgImageFetcher        - writes .../og.avif
 */

namespace App\Services\Pages;

use App\Enums\PageStatus;
use App\Jobs\BuildStyleGuideJob;
use App\Models\Page;
use App\Services\PublicSite\PublicUrlsChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PageDeleter
{
    // ──────────────────────────────────────────────
    // 1. delete()
    // ──────────────────────────────────────────────
    // Rows go first, in a transaction, so a failure leaves the page whole.
    // Files go after: a file left behind is only wasted space, while a row
    // pointing at a deleted file would break the page.
    public function delete(Page $page): void
    {
        $wasPublished = $page->status === PageStatus::Published;
        $websiteId = $page->website_id;
        $masters = $this->masterPaths($page);

        // Search engines hear about a published page leaving (spec 011).
        // Done before the delete, while the URL can still be built.
        if ($wasPublished) {
            app(PublicUrlsChanged::class)->forPage($page);
        }

        // Every public image of a page (tiles, card, section crops, OG
        // copy) lives in one folder, so one call removes them all.
        $publicFolder = "sites/{$websiteId}/pages/{$page->id}";

        DB::transaction(fn () => $page->delete());

        Storage::disk((string) config('uigarage.publishing.public_disk'))->deleteDirectory($publicFolder);
        if ($masters !== []) {
            Storage::disk((string) config('uigarage.publishing.masters_disk'))->delete($masters);
        }

        Log::info('Page deleted from admin', ['page_id' => $page->id, 'website_id' => $websiteId]);

        // A published page fed the website's style guide; rebuild it so the
        // guide stops showing this page's fonts and colours (spec 006).
        if ($wasPublished) {
            BuildStyleGuideJob::dispatch($websiteId);
        }
    }

    // ──────────────────────────────────────────────
    // 2. masterPaths()
    // ──────────────────────────────────────────────
    // Read before the delete, because the captures rows go with the page.
    /** @return list<string> */
    private function masterPaths(Page $page): array
    {
        $paths = [];

        // Skip captures that never stored a master file (failed runs).
        foreach ($page->captures()->pluck('master_path') as $path) {
            if (is_string($path) && $path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
