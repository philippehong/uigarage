<?php

/**
 * PingIndexNowJob
 *
 * Tells search engines (through IndexNow) that some public URLs changed,
 * so a new or removed page is re-crawled in minutes instead of days
 * (spec 011, US4, FR-019).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - queue, tries, backoff
 * 2. handle()  - one POST with every URL
 * 3. failed()  - log with context
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\PublicUrlsChanged - dispatches it
 * @see https://www.indexnow.org/documentation
 */

namespace App\Jobs;

use App\Exceptions\IndexNowException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PingIndexNowJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // A missed ping only means a slower re-crawl, so a few tries is enough.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** @param  list<string>  $urls */
    public function __construct(public array $urls) {}

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // IndexNow takes up to 10,000 URLs of one host per call. The key file
    // at keyLocation proves we own the host.
    public function handle(): void
    {
        $key = (string) config('uigarage.indexnow.key');
        if ($key === '' || $this->urls === []) {
            return;
        }

        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        try {
            $response = Http::timeout(15)
                ->retry(2, 100, throw: false)
                ->asJson()
                ->post((string) config('uigarage.indexnow.endpoint'), [
                    'host' => $host,
                    'key' => $key,
                    'keyLocation' => route('indexnow.key'),
                    'urlList' => array_slice($this->urls, 0, 10000),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('IndexNow connection failed', ['urls' => count($this->urls), 'error' => $e->getMessage()]);

            throw new IndexNowException('Connection to IndexNow failed', 0, $e);
        }

        // 200 and 202 both mean "received". Anything else is worth a retry.
        if (! in_array($response->status(), [200, 202], true)) {
            Log::warning('IndexNow refused the ping', ['status' => $response->status(), 'urls' => count($this->urls)]);

            throw new IndexNowException("IndexNow returned {$response->status()}");
        }
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    // Nothing else to undo: search engines still find the page through
    // the sitemap, only later.
    public function failed(Throwable $e): void
    {
        Log::error('IndexNow ping gave up', ['urls' => $this->urls, 'error' => $e->getMessage()]);
    }
}
