<?php

/**
 * ServerApi
 *
 * The station's side of the station API: small typed calls to the server,
 * each with a timeout, retries for network blips, and a clear exception.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. next()           - claim the next website, or null
 * 2. registerPage()   - page id for a discovered URL
 * 3. uploadMaster()   - send one master PNG
 * 4. postResult() / postFailure() / finish()
 * 4b. aiTasks() / postAiAnswer() - the AI steps after a website
 * 5. send()           - shared request, error handling and logging
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-api.md
 * @see .ai/rules/error-handling.md "External API Calls"
 */

namespace App\Services\StationClient;

use App\Exceptions\StationApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ServerApi
{
    // ──────────────────────────────────────────────
    // 1. next()
    // ──────────────────────────────────────────────
    /** @return array{website: array{id: int, domain: string, name: string}, pages: list<array{id: int, url: string, path: string}>, lessons?: array<string, mixed>, only_listed?: bool, skip_paths?: list<string>}|null */
    public function next(): ?array
    {
        $response = $this->send('next', fn (PendingRequest $http) => $http->post('next'));

        return $response->status() === 204 ? null : $response->json();
    }

    // ──────────────────────────────────────────────
    // 2. registerPage()
    // ──────────────────────────────────────────────
    public function registerPage(int $websiteId, string $url): int
    {
        $response = $this->send('register page', fn (PendingRequest $http) => $http->post("websites/{$websiteId}/pages", ['url' => $url]));

        return (int) $response->json('id');
    }

    // ──────────────────────────────────────────────
    // 3. uploadMaster()
    // ──────────────────────────────────────────────
    // Masters can be 50 MB, so this call gets a longer timeout than the
    // others. The file is streamed from disk, not read into memory.
    /** @param array{path: string, css_width: int, density: int, browser_version?: string|null} $master */
    public function uploadMaster(int $pageId, string $device, array $master): void
    {
        $this->send('upload master', function (PendingRequest $http) use ($pageId, $device, $master) {
            $stream = fopen($master['path'], 'r');

            if ($stream === false) {
                throw new StationApiException("Cannot open master file {$master['path']}");
            }

            return $http->timeout(300)
                ->attach('master', $stream, 'master.png')
                ->post("pages/{$pageId}/masters/{$device}", [
                    'css_width' => $master['css_width'],
                    'density' => $master['density'],
                    'browser_version' => $master['browser_version'] ?? null,
                ]);
        });
    }

    // ──────────────────────────────────────────────
    // 4. postResult() / postFailure() / finish()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $result */
    public function postResult(int $pageId, array $result): void
    {
        $this->send('post result', fn (PendingRequest $http) => $http->post("pages/{$pageId}/result", $result));
    }

    /** @param array{step: string, reason: string, message?: string|null} $failure */
    public function postFailure(int $pageId, array $failure): void
    {
        $this->send('post failure', fn (PendingRequest $http) => $http->post("pages/{$pageId}/failure", $failure));
    }

    public function finish(int $websiteId): void
    {
        $this->send('finish', fn (PendingRequest $http) => $http->post("websites/{$websiteId}/finish"));
    }

    // ──────────────────────────────────────────────
    // 4b. aiTasks() / postAiAnswer()
    // ──────────────────────────────────────────────
    // An AI answer can take a while to apply (a style guide rebuild, slug
    // renumbering), so these get 60 s instead of 15.
    // Where each kind of answer goes.
    private const ANSWER_PATHS = [
        'autofill' => 'websites/{id}/autofill-answer',
        'type_check' => 'pages/{id}/type-check-answer',
        'font_categories' => 'websites/{id}/font-categories-answer',
    ];

    /** @return list<array{kind: string, id: int, system: string, user: string, schema: array<string, mixed>}> */
    public function aiTasks(int $websiteId): array
    {
        // `kinds` tells the server which answers this station can post, so
        // a newer server never sends an older station a task it would
        // post to the wrong address.
        $response = $this->send('ai tasks', fn (PendingRequest $http) => $http->timeout(60)->post("websites/{$websiteId}/ai-tasks", [
            'kinds' => array_keys(self::ANSWER_PATHS),
        ]));

        /** @var list<array{kind: string, id: int, system: string, user: string, schema: array<string, mixed>}> $tasks */
        $tasks = array_values((array) $response->json('tasks', []));

        return $tasks;
    }

    /** @param array<string, mixed> $answer */
    public function postAiAnswer(string $kind, int $id, array $answer, string $driver): void
    {
        $path = str_replace('{id}', (string) $id, self::ANSWER_PATHS[$kind] ?? throw new StationApiException("Unknown AI task kind {$kind}"));

        $this->send("{$kind} answer", fn (PendingRequest $http) => $http->timeout(60)->post($path, ['answer' => $answer, 'driver' => $driver]));
    }

    // ──────────────────────────────────────────────
    // 5. send()
    // ──────────────────────────────────────────────
    // Retries only connection problems and 5xx answers. A 4xx means our
    // data is wrong, and sending it again would not help. The token is
    // never logged.
    /** @param callable(PendingRequest): Response $call */
    private function send(string $action, callable $call): Response
    {
        $baseUrl = rtrim((string) config('uigarage.station.server_url'), '/').'/api/station/';

        $http = Http::baseUrl($baseUrl)
            ->withToken((string) config('uigarage.station.token'))
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 1000, fn ($exception) => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && $exception->response->serverError()), throw: false);

        try {
            $response = $call($http);
        } catch (ConnectionException $e) {
            Log::error('Station API connection failed', ['action' => $action, 'error' => $e->getMessage()]);

            throw new StationApiException("Could not reach the server ({$action})", 0, $e);
        }

        if ($response->failed()) {
            Log::warning('Station API returned an error', [
                'action' => $action,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 2000),
            ]);

            throw new StationApiException("Server answered {$response->status()} to {$action}: ".mb_substr($response->body(), 0, 500));
        }

        return $response;
    }
}
