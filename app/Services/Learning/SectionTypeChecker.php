<?php

/**
 * SectionTypeChecker
 *
 * The AI type check (spec 008, story 3). After the station saves a page,
 * the AI reads each section's DOM facts and the station's guess, plus up
 * to 8 of the editor's closest past type fixes as examples, and changes a
 * type only when it is sure the guess is wrong. It runs through the same
 * command line AI as auto-fill (CliModel: Claude Code or Codex on
 * Philippe's subscription), so it costs no API money, and it is off when
 * that driver is "none".
 *
 * It never touches a type an editor chose, directly or through PageMemory,
 * and it only reads text facts: no screenshot is sent.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings     - prompt and limits
 * 2. isEnabled()  - driver set and the check not turned off
 * 3. check()      - one page: ask, then apply sure answers
 * 3b. aiRequest() / applyAnswer() - the same split in two, for the
 *     station's own Claude Code (StationAiController)
 * 4. candidates() - sections the AI may retype
 * 5. prompt()     - the facts, the type list and the examples
 * 6. schema()     - the JSON the answer must match
 * ---------------------------------------------------------
 *
 * Used by: App\Jobs\CheckSectionTypesJob, `sections:check-types`
 *
 * @see App\Services\Learning\FixExamples - picks the examples
 * @see App\Services\Autofill\CliModel - runs the AI
 */

namespace App\Services\Learning;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\AutofillException;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Services\Autofill\CliModel;
use App\Services\Review\SectionCutService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SectionTypeChecker
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // Bump when the prompt changes, so results can be compared per version.
    public const PROMPT_VERSION = 'type-check-1';

    private const SYSTEM = <<<'TXT'
        You check the section types of one web page for UI Garage, a library of real website sections.
        A capture script split the page into sections from its HTML and guessed each type with simple rules.
        You get each section's text facts (headings, headline, buttons, landmark tag, counts, place on the page) and the guessed type.
        You also get examples of guesses an editor corrected on other pages. Follow them: they show this editor's taxonomy.
        Change a type only when the guess is clearly wrong. Answer with "sure": true only then.
        Keep the guess (same type, "sure": false) when unsure. Use only the type slugs listed.
        TXT;

    public function __construct(
        private readonly CliModel $model,
        private readonly ReviewFixLog $fixLog,
        private readonly FixExamples $examples,
        private readonly SectionCutService $cuts,
    ) {}

    // ──────────────────────────────────────────────
    // 2. isEnabled()
    // ──────────────────────────────────────────────
    public function isEnabled(): bool
    {
        return (bool) config('uigarage.type_check.enabled', true) && $this->model->isConfigured();
    }

    // ──────────────────────────────────────────────
    // 3. check()
    // ──────────────────────────────────────────────
    // Returns how many types changed. A failed AI call changes nothing:
    // the station's guesses stay and the editor reviews as before.
    public function check(Page $page): int
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        $request = $this->aiRequest($page);
        if ($request === null) {
            return 0;
        }

        try {
            $answer = $this->model->complete($request['system'], $request['user'], $request['schema']);
        } catch (AutofillException $exception) {
            Log::warning('Section type check failed', ['page_id' => $page->id, 'error' => $exception->getMessage()]);

            return 0;
        }

        return $this->applyAnswer($page, $answer, $this->model->driver());
    }

    // ──────────────────────────────────────────────
    // 3b. aiRequest() / applyAnswer()
    // ──────────────────────────────────────────────
    // Null when there is nothing to ask: the check is off, the page is not
    // in review, or every section was typed by an editor. Such a page is
    // marked checked, so the station is not offered it again.
    /** @return array{system: string, user: string, schema: array<string, mixed>}|null */
    public function aiRequest(Page $page): ?array
    {
        if (! (bool) config('uigarage.type_check.enabled', true) || $page->status !== PageStatus::InReview) {
            return null;
        }

        $sections = $this->candidates($page);
        if ($sections->isEmpty()) {
            $page->forceFill(['type_checked_at' => now()])->save();

            return null;
        }

        $types = SectionType::query()->with('group')->orderBy('id')->get();
        $blocks = array_values($sections->map(fn (Section $section) => $this->fixLog->context($page, $section, Device::Desktop))->all());

        return [
            'system' => self::SYSTEM,
            'user' => $this->prompt($page, $sections, $blocks, $types, $this->examples->closest($blocks)),
            'schema' => $this->schema($types),
        ];
    }

    // Candidates are read again here: an editor may have retyped a section
    // while the AI was thinking, and that choice wins.
    /** @param array<string, mixed> $answer the AI's JSON, matching schema() */
    public function applyAnswer(Page $page, array $answer, string $driver): int
    {
        if ($page->status !== PageStatus::InReview) {
            return 0;
        }

        $sections = $this->candidates($page);
        $typeIds = SectionType::query()->pluck('id', 'slug');
        $changed = 0;
        foreach ((array) ($answer['sections'] ?? []) as $item) {
            $section = $sections->get((int) ($item['id'] ?? 0));
            $typeId = $typeIds[(string) ($item['type'] ?? '')] ?? null;

            if ($section === null || $typeId === null || ($item['sure'] ?? false) !== true || $typeId === $section->section_type_id) {
                continue;
            }

            // Saved quietly: the editor still sees "AI unsure" on it and
            // can change it back, which is then logged as a fix.
            $section->forceFill(['section_type_id' => $typeId, 'type_source' => Section::TYPE_FROM_AI])->save();
            $changed++;
        }

        if ($changed > 0) {
            // Slugs follow types ("features-2"), so they are rebuilt.
            $this->cuts->renumber($page);
        }

        $page->forceFill(['type_checked_at' => now()])->save();

        Log::info('Section type check', [
            'page_id' => $page->id,
            'checked' => $sections->count(),
            'changed' => $changed,
            'driver' => $driver,
            'prompt_version' => self::PROMPT_VERSION,
        ]);

        return $changed;
    }

    // ──────────────────────────────────────────────
    // 4. candidates()
    // ──────────────────────────────────────────────
    /** @return Collection<int, Section> keyed by id */
    private function candidates(Page $page): Collection
    {
        return $page->sections()
            ->with('sectionType')
            ->where('is_hidden', false)
            ->where(fn ($query) => $query->whereNull('type_source')->orWhere('type_source', Section::TYPE_FROM_AI))
            // Changed by an editor before spec 008 added type_source.
            ->whereNull('ai_suggestions')
            ->orderBy('position')
            ->get()
            ->keyBy('id');
    }

    // ──────────────────────────────────────────────
    // 5. prompt()
    // ──────────────────────────────────────────────
    /**
     * @param  Collection<int, Section>  $sections
     * @param  list<array<string, mixed>>  $blocks
     * @param  Collection<int, SectionType>  $types
     * @param  list<array{block: array<string, mixed>, was: string, is: string}>  $examples
     */
    private function prompt(Page $page, Collection $sections, array $blocks, Collection $types, array $examples): string
    {
        $ids = $sections->keys()->values();

        $facts = [
            'page' => ['url' => $page->url, 'page_type' => $page->pageType?->slug],
            'section_types' => $types->map(fn (SectionType $type) => "{$type->slug}: {$type->name} ({$type->group->name})")->values()->all(),
            'editor_corrections' => array_map(fn (array $example) => [
                'block' => $example['block'],
                'guessed' => $example['was'],
                'editor_chose' => $example['is'],
            ], $examples),
            'sections' => array_map(fn (array $block, int $index) => [
                'id' => $ids[$index],
                'guessed_type' => $block['type'] ?? null,
                ...array_diff_key($block, array_flip(['type', 'path', 'page_type', 'page_height', 'reason'])),
            ], $blocks, array_keys($blocks)),
        ];

        return (string) json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ──────────────────────────────────────────────
    // 6. schema()
    // ──────────────────────────────────────────────
    /**
     * @param  Collection<int, SectionType>  $types
     * @return array<string, mixed>
     */
    private function schema(Collection $types): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['sections'],
            'properties' => [
                'sections' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['id', 'type', 'sure'],
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'type' => ['type' => 'string', 'enum' => $types->pluck('slug')->values()->all()],
                            'sure' => ['type' => 'boolean'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
