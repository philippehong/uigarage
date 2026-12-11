<?php

/**
 * CaptureRunner
 *
 * Runs the capture script from the Mac mini prototype for one website and
 * returns its JSON output. JSON in on stdin, JSON out on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. run()    - start the script, wait, decode, check the shape
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-capture-runner.md
 */

namespace App\Services\StationClient;

use App\Exceptions\CaptureRunnerException;
use Illuminate\Support\Facades\Process;

class CaptureRunner
{
    // ──────────────────────────────────────────────
    // 1. run()
    // ──────────────────────────────────────────────
    // The command comes from config (split on spaces), so the prototype can
    // live anywhere. A crash or bad output throws, and the worker marks the
    // run's pages as failed.
    /**
     * @param  array<string, mixed>  $input
     * @return array{pages: list<array<string, mixed>>, icon: string|null} the pages and the site icon path (spec 004)
     */
    public function run(array $input): array
    {
        $command = preg_split('/\s+/', trim((string) config('uigarage.station.capture_command'))) ?: [];

        $result = Process::path(base_path())
            ->timeout((int) config('uigarage.station.capture_timeout'))
            ->input((string) json_encode($input))
            ->run($command);

        if ($result->failed()) {
            throw new CaptureRunnerException('Capture script failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 900));
        }

        $output = json_decode($result->output(), true);

        if (! is_array($output) || ! isset($output['pages']) || ! is_array($output['pages'])) {
            throw new CaptureRunnerException('Capture script printed no valid JSON with a "pages" list.');
        }

        return [
            'pages' => array_values($output['pages']),
            'icon' => is_string($output['icon'] ?? null) ? $output['icon'] : null,
        ];
    }
}
