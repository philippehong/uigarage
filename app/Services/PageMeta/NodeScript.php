<?php

/**
 * NodeScript
 *
 * Runs one of our small Node scripts with a JSON object on stdin and reads
 * the JSON object it prints. Shared by the meta and OG image fetchers so
 * both handle crashes and bad output the same way.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. run() - start Node, check the exit code, decode stdout
 * ---------------------------------------------------------
 *
 * @see App\Services\PageMeta\PageMetaFetcher
 * @see App\Services\PageMeta\OgImageFetcher
 */

namespace App\Services\PageMeta;

use App\Exceptions\PageMetaException;
use Illuminate\Support\Facades\Process;

class NodeScript
{
    // ──────────────────────────────────────────────
    // 1. run()
    // ──────────────────────────────────────────────
    // The scripts have their own download timeouts; the process limit is a
    // safety net for a script that hangs.
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function run(string $script, array $input, int $timeout = 60): array
    {
        $result = Process::path(base_path())
            ->timeout($timeout)
            ->input((string) json_encode($input))
            ->run([(string) config('uigarage.publishing.node_binary'), $script]);

        if ($result->failed()) {
            throw new PageMetaException(basename($script).' failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 500));
        }

        $decoded = json_decode($result->output(), true);

        if (! is_array($decoded)) {
            throw new PageMetaException(basename($script).' printed no valid JSON.');
        }

        return $decoded;
    }
}
