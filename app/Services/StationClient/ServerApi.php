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
    /** @return array{website: array{id: int, domain: string, name: string}, pages: list<array{id: int, url: string, path: string}>}|null */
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

    // The site icon PNG the capture script wrote (spec 004).
    public function uploadIcon(int $websiteId, string $path): void
    {
        $this->send('upload icon', function (PendingRequest $http) use ($websiteId, $path) {
            $stream = fopen($path, 'r');

            if ($stream === false) {
                throw new StationApiException("Cannot open icon file {$path}");
            }

            return $http->attach('icon', $stream, 'icon.png')->post("websites/{$websiteId}/icon");
        });
    }

    public function finish(int $websiteId): void
    {
        $this->send('finish', fn (PendingRequest $http) => $http->post("websites/{$websiteId}/finish"));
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
