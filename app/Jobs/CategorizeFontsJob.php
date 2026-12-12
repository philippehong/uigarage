<?php

/**
 * CategorizeFontsJob
 *
 * Asks the AI for the category of a website's fonts that the free rules
 * could not settle (spec 012). Only when the server itself has an AI
 * driver; otherwise the station asks during its AI steps. Default queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - tries, timeout under the queue's retry_after
 * 2. handle() - the website's fonts, one question, store the answers
 * 3. failed() - log with context; the fonts keep their rule-based guess
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\FontCategorizer
 * @see App\Http\Controllers\Station\WebsiteFinishController - dispatches it
 */

namespace App\Jobs;

use App\Exceptions\AutofillException;
use App\Models\Font;
use App\Services\Autofill\CliModel;
use App\Services\Fonts\FontCategorizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class CategorizeFontsJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // Same limits as AutofillWebsiteJob: one AI call, under 90 s.
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $websiteId) {}

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(FontCategorizer $categorizer, CliModel $model): void
    {
        if (! $model->isConfigured()) {
            return;
        }

        $fonts = Font::query()
            ->whereHas('pages', fn ($pages) => $pages->where('website_id', $this->websiteId))
            ->orderBy('id')
            ->get();
        $question = $categorizer->aiRequest($fonts);
        if ($question === null) {
            return;
        }

        try {
            $categorizer->applyAiAnswer($model->complete($question['system'], $question['user'], $question['schema']));
        } catch (AutofillException $e) {
            Log::warning('Font categories AI step failed', ['website_id' => $this->websiteId, 'error' => $e->getMessage()]);
        }
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('CategorizeFontsJob failed', ['website_id' => $this->websiteId, 'error' => $exception->getMessage()]);
    }
}
