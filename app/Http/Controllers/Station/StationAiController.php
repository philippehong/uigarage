<?php

/**
 * StationAiController
 *
 * The AI steps after a capture, run by the station. The server (in Docker)
 * has no Claude Code; the station's Mac does. So after finishing a
 * website, the station asks here for the AI questions, runs each one with
 * its own Claude Code, and posts every answer back. The server applies
 * them with the usual rules: only empty fields, never an editor's choice.
 *
 *   POST /api/station/websites/{website}/ai-tasks         - the questions
 *   POST /api/station/websites/{website}/autofill-answer  - one answer
 *   POST /api/station/pages/{page}/type-check-answer      - one answer
 *   POST /api/station/websites/{website}/font-categories-answer - one answer (spec 012)
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. tasks()            - auto-fill rules now, then the AI questions left
 * 2. autofillAnswer()   - industry, styles and page types for the website
 * 3. typeCheckAnswer()  - section types for one page
 * 4. fontCategoriesAnswer() - categories for the website's unclear fonts
 * 5. ensureLastStation() - only the station that captured the website
 * ---------------------------------------------------------
 *
 * @see App\Services\StationClient\StationWorker::runAiSteps() - the caller
 * @see specs/001-first-real-slice/contracts/station-api.md
 */

namespace App\Http\Controllers\Station;

use App\Enums\PageStatus;
use App\Http\Middleware\AuthenticateStation;
use App\Models\Font;
use App\Models\Page;
use App\Models\Station;
use App\Models\Website;
use App\Services\Autofill\CliModel;
use App\Services\Autofill\WebsiteAutofill;
use App\Services\Fonts\FontCategorizer;
use App\Services\Learning\SectionTypeChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StationAiController extends StationController
{
    private const DRIVERS = ['claude-cli', 'codex-cli'];

    // ──────────────────────────────────────────────
    // 1. tasks()
    // ──────────────────────────────────────────────
    // Example answer:
    //   {"tasks": [{"kind": "autofill", "id": 5, "system": "...", "user": "...", "schema": {...}},
    //              {"kind": "type_check", "id": 14, ...}]}
    // When the server has its own AI driver, its queued jobs do this work,
    // so the list is empty and nothing is asked twice.
    public function tasks(Request $request, Website $website, CliModel $model, WebsiteAutofill $autofill, SectionTypeChecker $checker, FontCategorizer $fonts): JsonResponse
    {
        $this->ensureLastStation($website, AuthenticateStation::station($request));

        if ($model->isConfigured()) {
            return response()->json(['tasks' => []]);
        }

        // The free rules first (description, page types from the address),
        // so the AI is only asked about what they could not fill.
        $autofill->run($website, useAi: false);

        $tasks = [];
        if (($question = $autofill->aiRequest($website)) !== null) {
            $tasks[] = ['kind' => 'autofill', 'id' => $website->id, ...$question];
        }

        $pages = $website->pages()
            ->where('status', PageStatus::InReview)
            ->whereNull('type_checked_at')
            ->orderBy('id')
            ->get();
        foreach ($pages as $page) {
            if (($question = $checker->aiRequest($page)) !== null) {
                $tasks[] = ['kind' => 'type_check', 'id' => $page->id, ...$question];
            }
        }

        // Font categories only for a station that says it knows the task.
        // An older station posts every answer it does not know to the
        // type-check address, so it must never be sent one (spec 012).
        $kinds = (array) $request->input('kinds', ['autofill', 'type_check']);
        if (in_array('font_categories', $kinds, true)) {
            $websiteFonts = Font::query()
                ->whereHas('pages', fn ($pages) => $pages->where('website_id', $website->id))
                ->orderBy('id')
                ->get();
            if (($question = $fonts->aiRequest($websiteFonts)) !== null) {
                $tasks[] = ['kind' => 'font_categories', 'id' => $website->id, ...$question];
            }
        }

        return response()->json(['tasks' => $tasks]);
    }

    // ──────────────────────────────────────────────
    // 2. autofillAnswer()
    // ──────────────────────────────────────────────
    public function autofillAnswer(Request $request, Website $website, WebsiteAutofill $autofill): JsonResponse
    {
        $this->ensureLastStation($website, AuthenticateStation::station($request));
        $data = $request->validate([
            'answer' => ['required', 'array'],
            'driver' => ['required', 'string', 'in:'.implode(',', self::DRIVERS)],
        ]);

        return response()->json(['filled' => $autofill->applyAiAnswer($website, $data['answer'], $data['driver'])]);
    }

    // ──────────────────────────────────────────────
    // 3. typeCheckAnswer()
    // ──────────────────────────────────────────────
    public function typeCheckAnswer(Request $request, Page $page, SectionTypeChecker $checker): JsonResponse
    {
        $this->ensureLastStation($page->website, AuthenticateStation::station($request));
        $data = $request->validate([
            'answer' => ['required', 'array'],
            'driver' => ['required', 'string', 'in:'.implode(',', self::DRIVERS)],
        ]);

        return response()->json(['changed' => $checker->applyAnswer($page, $data['answer'], $data['driver'])]);
    }

    // ──────────────────────────────────────────────
    // 4. fontCategoriesAnswer()
    // ──────────────────────────────────────────────
    // Fonts are shared between websites, so the answer may only fill
    // fonts that still have no category or a weak CSS guess.
    public function fontCategoriesAnswer(Request $request, Website $website, FontCategorizer $fonts): JsonResponse
    {
        $this->ensureLastStation($website, AuthenticateStation::station($request));
        $data = $request->validate([
            'answer' => ['required', 'array'],
            'driver' => ['required', 'string', 'in:'.implode(',', self::DRIVERS)],
        ]);

        return response()->json(['changed' => $fonts->applyAiAnswer($data['answer'])]);
    }

    // ──────────────────────────────────────────────
    // 5. ensureLastStation()
    // ──────────────────────────────────────────────
    // The website is no longer "capturing" here (the station finished it),
    // so the claim check is looser: the station must be the one that took
    // it last. Another station's token gets a 409.
    private function ensureLastStation(Website $website, Station $station): void
    {
        abort_if($website->claimed_by_station_id !== $station->id, 409, 'This website was not captured by this station.');
    }
}
