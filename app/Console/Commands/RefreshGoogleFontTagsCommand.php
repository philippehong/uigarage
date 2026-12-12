<?php

/**
 * RefreshGoogleFontTagsCommand (`fonts:refresh-google-tags`)
 *
 * Downloads Google Fonts' open tag file and rewrites
 * resources/data/google-font-categories.json (spec 012). Run it now and
 * then to pick up new Google families; commit the result. Captures only
 * read the committed file, never the network.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - no options
 * 2. handle()  - download, parse, write, report
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\GoogleFontTags
 */

namespace App\Console\Commands;

use App\Services\Fonts\GoogleFontTags;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// ──────────────────────────────────────────────
// 1. Signature
// ──────────────────────────────────────────────
#[Signature('fonts:refresh-google-tags')]
#[Description('Rebuild the Google Fonts category file from Google\'s open font tags')]
class RefreshGoogleFontTagsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // A failed or tiny download leaves the old file alone, so a bad day
    // on GitHub never empties every font's category.
    public function handle(): int
    {
        try {
            $response = Http::timeout(30)->retry(2, 500)->get(GoogleFontTags::SOURCE_URL);
        } catch (ConnectionException $e) {
            Log::warning('Google font tags download failed', ['error' => $e->getMessage()]);
            $this->error('Could not reach GitHub. The old file is kept.');

            return self::FAILURE;
        }

        $answers = $response->successful() ? GoogleFontTags::parseCsv($response->body()) : [];
        if (count($answers) < 500) {
            $this->error('The download looked wrong (status '.$response->status().', '.count($answers).' families). The old file is kept.');

            return self::FAILURE;
        }

        file_put_contents(
            resource_path(GoogleFontTags::FILE),
            json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n",
        );
        $this->info(count($answers).' Google families written to resources/'.GoogleFontTags::FILE.'. Run fonts:categorize to apply them.');

        return self::SUCCESS;
    }
}
