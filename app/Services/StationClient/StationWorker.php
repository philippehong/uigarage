<?php

/**
 * StationWorker
 *
 * One station cycle: claim a website, run the capture script, send every
 * page's masters and result (or failure) to the server, then finish.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. runOnce()      - one website end to end; false when there was no work
 * 2. sendPage()     - register, upload masters, post result or failure
 * 3. failAll()      - the script crashed: report every known page failed
 * ---------------------------------------------------------
 *
 * @see App\Console\Commands\StationWorkCommand - the loop around it
 */

namespace App\Services\StationClient;

use App\Exceptions\CaptureRunnerException;
use App\Exceptions\StationApiException;
use Illuminate\Support\Facades\Log;

class StationWorker
{
    public function __construct(
        private readonly ServerApi $api,
        private readonly CaptureRunner $runner,
    ) {}

    // ──────────────────────────────────────────────
    // 1. runOnce()
    // ──────────────────────────────────────────────
    public function runOnce(): bool
    {
        $work = $this->api->next();

        if ($work === null) {
            return false;
        }

        $website = $work['website'];

        try {
            $pages = $this->runner->run([
                'website' => $website,
                'pages' => array_map(fn (array $page) => ['id' => $page['id'], 'url' => $page['url']], $work['pages']),
                'work_dir' => config('uigarage.station.work_dir').'/'.$website['id'],
                'devices' => ['desktop', 'tablet', 'mobile'],
                'max_pages' => (int) config('uigarage.station.max_pages'),
                // Older servers send no lessons; the script then uses its
                // plain rules.
                'lessons' => $work['lessons'] ?? null,
                'only_listed' => (bool) ($work['only_listed'] ?? false),
                // Pages the server already has, so "Find new pages" skips them.
                'skip_paths' => $work['skip_paths'] ?? [],
            ]);
        } catch (CaptureRunnerException $e) {
            Log::error('Capture script failed', ['website_id' => $website['id'], 'error' => $e->getMessage()]);
            $this->failAll($work['pages'], $e->getMessage());
            $this->api->finish($website['id']);

            return true;
        }

        foreach ($pages as $page) {
            $this->sendPage($website['id'], $page);
        }

        $this->api->finish($website['id']);

        return true;
    }

    // ──────────────────────────────────────────────
    // 2. sendPage()
    // ──────────────────────────────────────────────
    // A server refusal for one page (bad box, unknown type) is logged and
    // reported as a failure, so one bad page never blocks the website.
    /** @param array<string, mixed> $page */
    private function sendPage(int $websiteId, array $page): void
    {
        $pageId = $this->api->registerPage($websiteId, (string) $page['url']);

        if (($page['status'] ?? null) !== 'ok') {
            $failure = (array) ($page['failure'] ?? []);
            $this->api->postFailure($pageId, [
                'step' => (string) ($failure['step'] ?? 'capture'),
                'reason' => (string) ($failure['reason'] ?? 'timeout'),
                'message' => isset($failure['message']) ? (string) $failure['message'] : null,
            ]);

            return;
        }

        try {
            foreach ((array) ($page['masters'] ?? []) as $device => $master) {
                $this->api->uploadMaster($pageId, (string) $device, $master);
            }

            $this->api->postResult($pageId, (array) ($page['result'] ?? []));
        } catch (StationApiException $e) {
            Log::warning('Station could not send a page', ['page_id' => $pageId, 'url' => $page['url'], 'error' => $e->getMessage()]);
            $this->api->postFailure($pageId, [
                'step' => 'segment',
                'reason' => 'segment_failed',
                'message' => mb_substr($e->getMessage(), 0, 1000),
            ]);
        }
    }

    // ──────────────────────────────────────────────
    // 3. failAll()
    // ──────────────────────────────────────────────
    /** @param list<array{id: int, url: string, path: string}> $pages */
    private function failAll(array $pages, string $message): void
    {
        foreach ($pages as $page) {
            $this->api->postFailure($page['id'], [
                'step' => 'capture',
                'reason' => 'timeout',
                'message' => mb_substr($message, 0, 1000),
            ]);
        }
    }
}
