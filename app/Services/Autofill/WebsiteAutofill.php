<?php

/**
 * WebsiteAutofill
 *
 * Fills a website's empty review fields so the editor only checks them
 * (spec 006). Free rules first, then one AI call for the rest:
 *
 *   - Website description: the home page's meta or OG description.
 *   - Page types: address and title rules (PageTypeGuesser).
 *   - Main industry, second industry, styles, and page types the rules
 *     missed: one request to the AI command line tool (CliModel), only
 *     when something is still empty and the driver is on.
 *
 * Only empty fields are filled, so an editor's choice is never replaced.
 * With $force, fields auto-fill filled before are filled again too. Every
 * filled field is recorded in websites.autofill, so review can say
 * "suggested".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. run()            - rules, then AI, then record what changed
 * 1b. aiRequest() / applyAiAnswer() - the AI step split in two, for the
 *     station: it asks the question with its own Claude Code and posts
 *     the answer back (StationAiController)
 * 2. fillDescription() - home page meta or OG description
 * 3. fillPageTypes()   - rules for pages without a type
 * 4. askAi()          - needs(), then request(), then applyAnswer()
 * 5. facts()          - the JSON facts we send
 * 6. schema()         - the JSON shape the AI must answer with
 * 7. Helpers          - open pages, may-fill check, slug lookups
 * 8. SYSTEM           - the instructions
 * ---------------------------------------------------------
 *
 * @see App\Services\Autofill\CliModel  - runs claude-cli or codex-cli
 * @see App\Jobs\AutofillWebsiteJob     - runs this after a capture
 * @see App\Console\Commands\WebsitesAutofillCommand - runs it by hand
 */

namespace App\Services\Autofill;

use App\Enums\PageStatus;
use App\Exceptions\AutofillException;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Style;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use App\Support\PageTypeGuesser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class WebsiteAutofill
{
    // The AI suggests at most this many styles; the editor can add more.
    private const MAX_STYLES = 3;

    /** @var list<string> fields filled in this run */
    private array $filled = [];

    public function __construct(private readonly CliModel $model) {}

    // ──────────────────────────────────────────────
    // 1. run()
    // ──────────────────────────────────────────────
    /** @return list<string> the fields that were filled, e.g. ["description", "industry", "page_type:12"] */
    public function run(Website $website, bool $useAi = true, bool $force = false): array
    {
        $this->filled = [];
        $previous = (array) ($website->autofill['fields'] ?? []);
        $pages = $this->openPages($website);

        $this->fillDescription($website, $pages, $previous, $force);
        $this->fillPageTypes($pages, $previous, $force);

        if ($useAi && $this->model->isConfigured()) {
            $this->askAi($website, $pages, $previous, $force);
        }

        $this->record($website, $previous, $useAi && $this->model->isConfigured() ? $this->model->driver() : 'rules');

        return $this->filled;
    }

    // ──────────────────────────────────────────────
    // 1b. aiRequest() / applyAiAnswer()
    // ──────────────────────────────────────────────
    // The server has no Claude Code, the station does. So the server hands
    // out the question and applies the answer, with the same rules as
    // run(): only empty fields, never an editor's choice.
    /** @return array{system: string, user: string, schema: array<string, mixed>}|null null when nothing is left to fill */
    public function aiRequest(Website $website): ?array
    {
        $previous = (array) ($website->autofill['fields'] ?? []);
        $pages = $this->openPages($website);

        return $this->request($website, $pages, $this->needs($website, $pages, $previous, false));
    }

    /**
     * @param  array<string, mixed>  $answer  the AI's JSON, matching schema()
     * @return list<string> the fields that were filled
     */
    public function applyAiAnswer(Website $website, array $answer, string $driver): array
    {
        $this->filled = [];
        $previous = (array) ($website->autofill['fields'] ?? []);
        $pages = $this->openPages($website);

        $this->applyAnswer($website, $this->needs($website, $pages, $previous, false), $answer);
        $this->record($website, $previous, $driver);

        return $this->filled;
    }

    // Remembers which fields auto-fill filled, so review can say
    // "suggested" and --force may refill them later.
    /** @param list<string> $previous */
    private function record(Website $website, array $previous, string $driver): void
    {
        if ($this->filled === []) {
            return;
        }

        $website->forceFill([
            'autofill' => [
                'fields' => array_values(array_unique([...$previous, ...$this->filled])),
                'driver' => $driver,
            ],
            'autofilled_at' => now(),
        ])->save();
    }

    // ──────────────────────────────────────────────
    // 2. fillDescription()
    // ──────────────────────────────────────────────
    // The home page's own description is the site describing itself, which
    // is what the website description is for. Other pages describe one
    // topic, so they are a fallback only when there is no home page.
    /**
     * @param  Collection<int, Page>  $pages
     * @param  list<string>  $previous
     */
    private function fillDescription(Website $website, Collection $pages, array $previous, bool $force): void
    {
        if (! $this->mayFill($website->description, 'description', $previous, $force)) {
            return;
        }

        $home = $pages->first(fn (Page $page) => $page->pageType?->slug === 'home' || $page->path === '/');
        $sources = $home !== null ? collect([$home]) : $pages;

        $text = $sources
            ->map(fn (Page $page) => $page->meta_description ?? $page->og_description)
            ->first(fn (?string $value) => $value !== null && trim($value) !== '');

        if ($text !== null) {
            $website->forceFill(['description' => trim($text)])->save();
            $this->filled[] = 'description';
        }
    }

    // ──────────────────────────────────────────────
    // 3. fillPageTypes()
    // ──────────────────────────────────────────────
    /**
     * @param  Collection<int, Page>  $pages
     * @param  list<string>  $previous
     */
    private function fillPageTypes(Collection $pages, array $previous, bool $force): void
    {
        foreach ($pages as $page) {
            if (! $this->mayFill($page->page_type_id, "page_type:{$page->id}", $previous, $force)) {
                continue;
            }

            $slug = PageTypeGuesser::guess($page->path, $page->original_title, $page->og_title);
            $typeId = $slug === null ? null : PageType::where('slug', $slug)->value('id');

            if ($typeId !== null) {
                $page->forceFill(['page_type_id' => $typeId])->save();
                $page->load('pageType');
                $this->filled[] = "page_type:{$page->id}";
            }
        }
    }

    // ──────────────────────────────────────────────
    // 4. askAi()
    // ──────────────────────────────────────────────
    // One request per website. Skipped when nothing is left to fill. Any
    // answer that is not on our lists is dropped, never created.
    /**
     * @param  Collection<int, Page>  $pages
     * @param  list<string>  $previous
     */
    private function askAi(Website $website, Collection $pages, array $previous, bool $force): void
    {
        $needs = $this->needs($website, $pages, $previous, $force);
        $request = $this->request($website, $pages, $needs);

        if ($request === null) {
            return;
        }

        try {
            $answer = $this->model->complete($request['system'], $request['user'], $request['schema']);
        } catch (AutofillException $exception) {
            Log::warning('Website auto-fill AI failed', ['website_id' => $website->id, 'error' => $exception->getMessage()]);

            return;
        }

        $this->applyAnswer($website, $needs, $answer);
    }

    // What is still open to the AI.
    /**
     * @param  Collection<int, Page>  $pages
     * @param  list<string>  $previous
     * @return array{industry: bool, second: bool, styles: bool, untyped: Collection<int, Page>}
     */
    private function needs(Website $website, Collection $pages, array $previous, bool $force): array
    {
        return [
            'industry' => $this->mayFill($website->industry_id, 'industry', $previous, $force),
            'second' => $this->mayFill($website->secondary_industry_id, 'second_industry', $previous, $force),
            'styles' => $this->mayFill($website->styles()->exists() ? true : null, 'styles', $previous, $force),
            'untyped' => $pages->filter(fn (Page $page) => $page->page_type_id === null),
        ];
    }

    /**
     * @param  Collection<int, Page>  $pages
     * @param  array{industry: bool, second: bool, styles: bool, untyped: Collection<int, Page>}  $needs
     * @return array{system: string, user: string, schema: array<string, mixed>}|null
     */
    private function request(Website $website, Collection $pages, array $needs): ?array
    {
        if (! $needs['industry'] && ! $needs['second'] && ! $needs['styles'] && $needs['untyped']->isEmpty()) {
            return null;
        }

        return [
            'system' => self::SYSTEM,
            'user' => (string) json_encode($this->facts($website, $pages), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'schema' => $this->schema(),
        ];
    }

    // Any answer that is not on our lists is dropped, never created.
    /**
     * @param  array{industry: bool, second: bool, styles: bool, untyped: Collection<int, Page>}  $needs
     * @param  array<string, mixed>  $answer
     */
    private function applyAnswer(Website $website, array $needs, array $answer): void
    {
        $industryId = $this->industryId($answer['industry'] ?? null);
        if ($needs['industry'] && $industryId !== null) {
            $website->forceFill(['industry_id' => $industryId])->save();
            $this->filled[] = 'industry';
        }

        $secondId = $this->industryId($answer['second_industry'] ?? null);
        if ($needs['second'] && $secondId !== null && $secondId !== $website->industry_id) {
            $website->forceFill(['secondary_industry_id' => $secondId])->save();
            $this->filled[] = 'second_industry';
        }

        $styleIds = Style::query()
            ->whereIn('slug', array_slice(array_filter((array) ($answer['styles'] ?? []), 'is_string'), 0, self::MAX_STYLES))
            ->limit(PageReviewService::MAX_WEBSITE_STYLES)
            ->pluck('id');
        if ($needs['styles'] && $styleIds->isNotEmpty()) {
            $website->styles()->sync($styleIds->all());
            $this->filled[] = 'styles';
        }

        foreach ((array) ($answer['page_types'] ?? []) as $item) {
            $page = $needs['untyped']->firstWhere('id', (int) ($item['page_id'] ?? 0));
            $typeId = PageType::where('slug', (string) ($item['page_type'] ?? ''))->value('id');

            if ($page !== null && $typeId !== null) {
                $page->forceFill(['page_type_id' => $typeId])->save();
                $this->filled[] = "page_type:{$page->id}";
            }
        }
    }

    // ──────────────────────────────────────────────
    // 5. facts()
    // ──────────────────────────────────────────────
    // What we know, plus the allowed values. Pages carry their address and
    // head tags so the AI can tell a pricing page from a blog post.
    /**
     * @param  Collection<int, Page>  $pages
     * @return array<string, mixed>
     */
    private function facts(Website $website, Collection $pages): array
    {
        return [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'description' => $website->description,
            ],
            'pages' => $pages->map(fn (Page $page) => [
                'page_id' => $page->id,
                'address' => $page->path,
                'title' => $page->original_title,
                'og_title' => $page->og_title,
                'description' => $page->meta_description ?? $page->og_description,
                'page_type' => $page->pageType?->slug,
            ])->values()->all(),
            'allowed_industries' => Industry::query()->with('parent')->orderBy('id')->get()
                ->mapWithKeys(fn (Industry $industry) => [$industry->slug => $industry->parent ? "{$industry->parent->name} > {$industry->name}" : $industry->name])
                ->all(),
            'allowed_styles' => Style::query()->orderBy('position')->pluck('name', 'slug')->all(),
            'allowed_page_types' => PageType::query()->orderBy('position')->pluck('name', 'slug')->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 6. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['industry', 'second_industry', 'styles', 'page_types'],
            'properties' => [
                'industry' => ['type' => ['string', 'null']],
                'second_industry' => ['type' => ['string', 'null']],
                'styles' => ['type' => 'array', 'maxItems' => self::MAX_STYLES, 'items' => ['type' => 'string']],
                'page_types' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['page_id', 'page_type'],
                        'properties' => [
                            'page_id' => ['type' => 'integer'],
                            'page_type' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 7. Helpers
    // ──────────────────────────────────────────────
    // Pages an editor still works on, or that are live. Failed and queued
    // pages have no capture to judge.
    /** @return Collection<int, Page> */
    private function openPages(Website $website): Collection
    {
        return $website->pages()
            ->whereIn('status', [PageStatus::InReview, PageStatus::Approved, PageStatus::Published])
            ->with('pageType')
            ->orderBy('id')
            ->get();
    }

    // Empty fields are always open. A filled one is open only with
    // --force and only when auto-fill filled it, never an editor.
    /** @param list<string> $previous */
    private function mayFill(mixed $current, string $field, array $previous, bool $force): bool
    {
        if ($current === null || $current === '') {
            return true;
        }

        return $force && in_array($field, $previous, true);
    }

    private function industryId(mixed $slug): ?int
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $id = Industry::where('slug', $slug)->value('id');

        return $id === null ? null : (int) $id;
    }

    // ──────────────────────────────────────────────
    // 8. SYSTEM
    // ──────────────────────────────────────────────
    private const SYSTEM = <<<'TEXT'
        You tag websites for UI Garage, a library of real website designs.
        You get one website as JSON: its name, domain, description and its
        captured pages (address, title, description, type when known).

        Answer only with JSON that matches the schema:
        - industry: the slug from allowed_industries that best fits what the
          company sells. Prefer the most specific child ("SaaS > Payments").
        - second_industry: another slug from allowed_industries when the
          company clearly also fits a second one, else null. Never the same
          as industry.
        - styles: up to 3 slugs from allowed_styles that fit the look of the
          brand as far as the facts tell. Leave it empty when unsure.
        - page_types: for each page whose page_type is null, the slug from
          allowed_page_types that fits its address and title. Leave a page
          out when unsure.

        Use only slugs from the allowed lists. Never invent one.
        TEXT;
}
