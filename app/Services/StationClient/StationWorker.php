<?php

/**
 * StationWorker
 *
 * One station cycle: claim a website, run the capture script, send every
 * page's masters and result (or failure) to the server, then finish.
 * Then the AI steps, when this Mac has an AI driver (STATION_AI_DRIVER).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. runOnce()      - one website end to end; false when there was no work
 * 2. sendPage()     - register, upload masters, post result or failure
 * 3. failAll()      - the script crashed: report every known page failed
 * 4. runAiSteps()   - ask the server's AI questions with Claude Code, post answers
 * ---------------------------------------------------------
 *
 * @see App\Console\Commands\StationWorkCommand - the loop around it
 */

namespace App\Services\StationClient;

use App\Exceptions\AutofillException;
use App\Exceptions\CaptureRunnerException;
use App\Exceptions\StationApiException;
use App\Services\Autofill\CliModel;
use Illuminate\Support\Facades\Log;

class StationWorker
{
    public function __construct(
        private readonly ServerApi $api,
        private readonly CaptureRunner $runner,
        private readonly CliModel $model,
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
        $this->runAiSteps($website['id']);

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

    // ──────────────────────────────────────────────
    // 4. runAiSteps()
    // ──────────────────────────────────────────────
    // After the website is finished, so its pages are already in review
    // while the AI thinks. One failed question is logged and skipped: the
    // editor still reviews as before, and the rest still get answered.
    // Returns how many answers were sent.
    public function runAiSteps(int $websiteId): int
    {
        $model = $this->model->withDriver((string) config('uigarage.station.ai_driver', 'none'));
        if (! $model->isConfigured()) {
            return 0;
        }

        try {
            $tasks = $this->api->aiTasks($websiteId);
        } catch (StationApiException $e) {
            Log::warning('Station could not get the AI steps', ['website_id' => $websiteId, 'error' => $e->getMessage()]);

            return 0;
        }

        $sent = 0;
        foreach ($tasks as $task) {
            try {
                $answer = $model->complete((string) $task['system'], (string) $task['user'], (array) $task['schema']);
                $this->api->postAiAnswer((string) $task['kind'], (int) $task['id'], $answer, $model->driver());
                $sent++;
            } catch (AutofillException|StationApiException $e) {
                Log::warning('Station AI step failed', ['kind' => $task['kind'], 'id' => $task['id'], 'error' => $e->getMessage()]);
            }
        }

        Log::info('Station AI steps', ['website_id' => $websiteId, 'tasks' => count($tasks), 'answered' => $sent, 'driver' => $model->driver()]);

        return $sent;
    }
}
