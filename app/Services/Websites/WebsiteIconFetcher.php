<?php

/**
 * WebsiteIconFetcher
 *
 * Gets a website's icon as a 256x256 PNG and stores it on the public
 * images disk. The Node script (resources/node/fetch-icon.mjs) reads the
 * home page and manifest and picks the biggest icon; this class runs it,
 * stores the file and records the try on the website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fetch()     - run the script, store the PNG, update the website
 * 2. runScript() - call Node with JSON in and JSON out
 * 3. iconPath()  - id-based path, so a renamed slug never moves files
 * ---------------------------------------------------------
 *
 * @see resources/node/fetch-icon.mjs
 * @see App\Jobs\FetchWebsiteIconJob
 */

namespace App\Services\Websites;

use App\Exceptions\WebsiteIconException;
use App\Models\Website;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class WebsiteIconFetcher
{
    // ──────────────────────────────────────────────
    // 1. fetch()
    // ──────────────────────────────────────────────
    // Returns true when an icon was stored. "No readable icon" is a normal
    // answer: it is logged, the try is recorded, and any older icon stays.
    public function fetch(Website $website): bool
    {
        $temp = tempnam(sys_get_temp_dir(), 'ug-icon-').'.png';

        try {
            $result = $this->runScript("https://{$website->domain}/", $temp);

            if (($result['ok'] ?? false) !== true || ! is_file($temp)) {
                Log::info('No website icon found', ['website_id' => $website->id, 'message' => $result['message'] ?? null]);
                $website->forceFill(['icon_checked_at' => now()])->save();

                return false;
            }

            $path = $this->iconPath($website);
            $stored = Storage::disk(config('uigarage.publishing.public_disk'))->put($path, (string) file_get_contents($temp));

            if (! $stored) {
                throw new WebsiteIconException("Could not store the icon of website {$website->id}.");
            }

            $website->forceFill(['icon_path' => $path, 'icon_checked_at' => now()])->save();

            return true;
        } finally {
            @unlink($temp);
        }
    }

    // ──────────────────────────────────────────────
    // 2. runScript()
    // ──────────────────────────────────────────────
    // The script has its own 15 s timeout per download; the process limit
    // covers the page, the manifest and a few icon tries.
    /** @return array<string, mixed> */
    private function runScript(string $url, string $out): array
    {
        $result = Process::path(base_path())
            ->timeout(90)
            ->input((string) json_encode(['url' => $url, 'out' => $out]))
            ->run([config('uigarage.publishing.node_binary'), config('uigarage.publishing.icon_script')]);

        if ($result->failed()) {
            throw new WebsiteIconException('Icon script failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 500));
        }

        $decoded = json_decode($result->output(), true);

        if (! is_array($decoded)) {
            throw new WebsiteIconException('Icon script printed no valid JSON.');
        }

        return $decoded;
    }

    // ──────────────────────────────────────────────
    // 3. iconPath()
    // ──────────────────────────────────────────────
    private function iconPath(Website $website): string
    {
        return "sites/{$website->id}/icon.png";
    }
}
