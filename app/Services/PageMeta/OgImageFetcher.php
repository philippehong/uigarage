<?php

/**
 * OgImageFetcher
 *
 * Keeps our own AVIF copy of a page's Open Graph image (spec 006, US6),
 * at most 1200 px wide, on the public images disk. The site's address can
 * change or break, so the page view and social card read our copy.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. needsFetch() - the page has an address we have not copied yet
 * 2. fetch()      - run the script, store the file, save og_image
 * 3. path()       - id-based path, so a renamed slug never moves files
 * ---------------------------------------------------------
 *
 * @see resources/node/fetch-og-image.mjs
 * @see App\Jobs\FetchOgImageJob
 */

namespace App\Services\PageMeta;

use App\Exceptions\PageMetaException;
use App\Models\Page;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OgImageFetcher
{
    // ──────────────────────────────────────────────
    // 1. needsFetch()
    // ──────────────────────────────────────────────
    public static function needsFetch(Page $page): bool
    {
        return $page->og_image_url !== null
            && ($page->og_image['source_url'] ?? null) !== $page->og_image_url;
    }

    // ──────────────────────────────────────────────
    // 2. fetch()
    // ──────────────────────────────────────────────
    // Returns true when a copy was stored. A page whose address is gone
    // loses its old copy, so we never show an image the site dropped.
    public function fetch(Page $page): bool
    {
        $disk = Storage::disk((string) config('uigarage.publishing.public_disk'));

        if ($page->og_image_url === null) {
            if ($page->og_image !== null) {
                $disk->delete($page->og_image['path']);
                $page->forceFill(['og_image' => null])->save();
            }

            return false;
        }

        $temp = tempnam(sys_get_temp_dir(), 'ug-og-').'.avif';

        try {
            $result = NodeScript::run(
                (string) config('uigarage.publishing.og_image_script'),
                ['url' => $page->og_image_url, 'out' => $temp],
            );

            if (($result['ok'] ?? false) !== true || ! is_file($temp)) {
                Log::info('OG image not usable', ['page_id' => $page->id, 'message' => $result['message'] ?? null]);

                return false;
            }

            $path = $this->path($page);

            if (! $disk->put($path, (string) file_get_contents($temp))) {
                throw new PageMetaException("Could not store the OG image of page {$page->id}.");
            }

            $page->forceFill(['og_image' => [
                'path' => $path,
                'width' => (int) ($result['width'] ?? 0),
                'height' => (int) ($result['height'] ?? 0),
                'source_url' => $page->og_image_url,
            ]])->save();

            return true;
        } finally {
            @unlink($temp);
        }
    }

    // ──────────────────────────────────────────────
    // 3. path()
    // ──────────────────────────────────────────────
    private function path(Page $page): string
    {
        return "sites/{$page->website_id}/pages/{$page->id}/og.avif";
    }
}
