<?php

/**
 * StationResultWriter
 *
 * Saves one validated page result from the station: page fields, then the
 * page's sections with their tags, all in one transaction. A repeated post
 * replaces the sections, so a retry after a network cut never duplicates.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. write()            - the transaction: page fields, sections, fonts, counts,
 *                         then the editor's earlier fixes replayed (PageMemory)
 * 1b. writeMeta()       - head tags from the station (spec 006 US6)
 *     guessPageType()  - rules on address, title and h1 when no type was sent
 * 2. writeSection()     - one section row plus its pivots
 * 3. syncKeywords()     - every keyword attaches, approved (spec 007)
 * 4. syncColors()       - background, accent and tone buckets
 * 5. lookups()          - slug to id maps, loaded once per result
 * ---------------------------------------------------------
 *
 * @see App\Http\Requests\Station\PageResultRequest - validates first
 * @see App\Support\ConfidenceRules                 - low confidence flags
 */

namespace App\Services\Station;

use App\Enums\ColorRole;
use App\Enums\KeywordStatus;
use App\Enums\PageStatus;
use App\Models\ColorBucket;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Services\Fonts\PageFonts;
use App\Services\Learning\PageMemory;
use App\Support\ConfidenceRules;
use App\Support\PageTitle;
use App\Support\PageTypeGuesser;
use App\Support\SectionBoxes;
use App\Support\SlugAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StationResultWriter
{
    public function __construct(
        private readonly PageFonts $pageFonts,
        private readonly PageMemory $memory,
    ) {}

    /** @var Collection<string, SectionType> */
    private Collection $types;

    /** @var Collection<string, int> */
    private Collection $styleIds;

    /** @var Collection<string, int> */
    private Collection $colorIds;

    /** @var Collection<string, int> */
    private Collection $keywordIds;

    // ──────────────────────────────────────────────
    // 1. write()
    // ──────────────────────────────────────────────
    /**
     * @param  array{sections: list<array<string, mixed>>, title: string|null, page_type: string|null, is_truncated: bool, tagger: array{driver: string|null, model: string|null, prompt_version: string|null}, fonts?: list<array{family: string, role: string, weights?: list<int>, uses?: int, source?: string|null, file_host?: string|null, uncertain?: bool}>|null, meta?: array{description: string|null, og_title: string|null, og_description: string|null, og_image: string|null, h1: string|null}|null}  $result  from PageResultRequest::result()
     * @return array{sections: int, low_confidence: int}
     */
    public function write(Page $page, array $result): array
    {
        $this->lookups($result['sections']);

        return DB::transaction(function () use ($page, $result) {
            // Sections are sorted by position so slugs ("features",
            // "features-2") follow the order people read the page in.
            $sections = collect($result['sections'])->sortBy('position')->values();
            $slugs = SlugAllocator::sequence(
                array_values($sections->map(fn (array $section) => (string) $section['section_type'])->all()),
            );

            // The editor's fixes on the old sections, replayed below on the
            // new ones (spec 008), so a recapture never undoes their work.
            $memory = $this->memory->remember($page);

            // Replace, never append: a retried post ends in the same state.
            $page->sections()->delete();

            // Every section spans the full page width (SectionBoxes), even
            // if an older station build sends a narrower box.
            $widths = SectionBoxes::widthsFor($page);

            $lowConfidence = 0;
            foreach ($sections as $index => $section) {
                $section['boxes'] = SectionBoxes::fullWidth((array) $section['boxes'], $widths);
                $lowConfidence += $this->writeSection($page, $section, $slugs[$index]);
            }

            // The site's HTML title is kept as-is; the name we show is our
            // own ("GitHub Pricing"), unless an editor chose one (PageTitle).
            $keepName = PageTitle::isCustom($page);
            $page->original_title = $result['title'] ?? $page->original_title;
            $page->page_type_id = $result['page_type'] !== null
                ? PageType::where('slug', $result['page_type'])->value('id')
                : $page->page_type_id;
            $this->writeMeta($page, $result['meta'] ?? null);
            // No type from the address: try the page's own words (spec 006).
            $page->page_type_id ??= $this->guessPageType($page, $result['meta'] ?? null);
            $page->is_truncated = $result['is_truncated'];
            // New sections, so the AI type check has not seen them yet.
            $page->type_checked_at = null;
            $page->tagger_driver = $result['tagger']['driver'];
            $page->tagger_model = $result['tagger']['model'];
            $page->prompt_version = $result['tagger']['prompt_version'];
            // After page_type_id, so an id-like URL can fall back to the type.
            $page->load(['website', 'pageType']);
            $page->title = $keepName ? $page->title : PageTitle::for($page);
            $page->low_confidence_count = $lowConfidence;
            $page->status = PageStatus::InReview;
            $page->submitted_at = now();
            $page->failed_step = null;
            $page->failure_reason = null;
            $page->failure_message = null;
            $page->save();

            // Replays types, names and cuts the editor fixed on this page
            // before. It renumbers and recounts when anything changed.
            $remembered = $memory === null ? 0 : $this->memory->apply($page, $memory);

            // Fonts (spec 006): the station's list when it sent one, else
            // worked out from the sections just saved (older stations).
            $this->pageFonts->save(
                $page,
                $result['fonts'] ?? $this->pageFonts->fromSections($page->sections()->get()),
            );

            return $remembered === 0
                ? ['sections' => $sections->count(), 'low_confidence' => $lowConfidence]
                : ['sections' => $page->sections()->count(), 'low_confidence' => $page->low_confidence_count];
        });
    }

    // ──────────────────────────────────────────────
    // 1b. writeMeta() and guessPageType()
    // ──────────────────────────────────────────────
    // Head tags (spec 006 US6). null means an older station sent none, so
    // the page keeps what it had. The OG image itself is fetched after
    // the write by FetchOgImageJob, outside this transaction.
    /** @param array{description: string|null, og_title: string|null, og_description: string|null, og_image: string|null, h1: string|null}|null $meta */
    private function writeMeta(Page $page, ?array $meta): void
    {
        if ($meta === null) {
            return;
        }

        $page->meta_description = $meta['description'];
        $page->og_title = $meta['og_title'];
        $page->og_description = $meta['og_description'];
        $page->og_image_url = $meta['og_image'];
        $page->meta_checked_at = now();
    }

    /** @param array{description: string|null, og_title: string|null, og_description: string|null, og_image: string|null, h1: string|null}|null $meta */
    private function guessPageType(Page $page, ?array $meta): ?int
    {
        $slug = PageTypeGuesser::guess($page->path, $page->original_title, $meta['og_title'] ?? null, $meta['h1'] ?? null);

        return $slug === null ? null : PageType::where('slug', $slug)->value('id');
    }

    // ──────────────────────────────────────────────
    // 2. writeSection()
    // ──────────────────────────────────────────────
    // Returns how many low-confidence fields the section has, so the page
    // can cache the total for the review queue.
    /** @param array<string, mixed> $data */
    private function writeSection(Page $page, array $data, string $slug): int
    {
        /** @var SectionType $type */
        $type = $this->types->get($data['section_type']);
        $keywords = array_values(collect((array) ($data['keywords'] ?? []))->map(fn ($keyword) => Str::lower(trim((string) $keyword)))->filter()->unique()->all());
        // Keywords are approved automatically since spec 007: nobody types
        // or checks them on the review screen any more.
        $pending = [];

        $lowConfidence = ConfidenceRules::lowConfidenceFields(
            array_values((array) ($data['uncertain_fields'] ?? [])),
            $type->slug,
            $type->group->slug,
            $data['landmark'] ?? null,
            $pending,
        );

        $section = Section::create([
            'page_id' => $page->id,
            'position' => (int) $data['position'],
            'slug' => $slug,
            'section_type_id' => $type->id,
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'layout_notes' => $data['layout_notes'] ?? null,
            'boxes' => $data['boxes'],
            'palette' => $data['palette'] ?? null,
            'structured_data' => $data['structured_data'] ?? null,
            'landmark' => $data['landmark'] ?? null,
            'uncertain_fields' => $data['uncertain_fields'] ?? null,
            'low_confidence_fields' => $lowConfidence,
            'pending_keywords' => null,
        ]);

        $section->styles()->sync(
            collect((array) ($data['styles'] ?? []))->map(fn ($slug) => $this->styleIds->get($slug))->filter()->unique()->all(),
        );
        $this->syncKeywords($section, $keywords);
        $this->syncColors($section, (array) ($data['colors'] ?? []));

        return count($lowConfidence);
    }

    // ──────────────────────────────────────────────
    // 3. syncKeywords()
    // ──────────────────────────────────────────────
    // Every keyword attaches. A new one is created as approved, and one
    // still pending from before spec 007 is approved now.
    /** @param list<string> $keywords */
    private function syncKeywords(Section $section, array $keywords): void
    {
        $section->keywords()->sync(
            collect($keywords)->map(fn (string $keyword) => $this->keywordIds->get($keyword))->filter()->all(),
        );
    }

    // ──────────────────────────────────────────────
    // 4. syncColors()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $colors */
    private function syncColors(Section $section, array $colors): void
    {
        $rows = [];

        foreach (['background' => ColorRole::Background, 'accent' => ColorRole::Accent] as $key => $role) {
            $id = isset($colors[$key]) ? $this->colorIds->get($colors[$key]) : null;
            if ($id !== null) {
                $rows[] = ['color_bucket_id' => $id, 'section_id' => $section->id, 'role' => $role->value];
            }
        }

        foreach ((array) ($colors['tones'] ?? []) as $tone) {
            $id = $this->colorIds->get($tone);
            if ($id !== null) {
                $rows[] = ['color_bucket_id' => $id, 'section_id' => $section->id, 'role' => ColorRole::Tone->value];
            }
        }

        // The same bucket twice in one role (two equal tones) would break
        // the pivot's primary key, so duplicates are dropped first.
        $unique = collect($rows)->unique(fn (array $row) => $row['color_bucket_id'].'-'.$row['role'])->values()->all();

        DB::table('color_bucket_section')->insert($unique);
    }

    // ──────────────────────────────────────────────
    // 5. lookups()
    // ──────────────────────────────────────────────
    /** @param list<array<string, mixed>> $sections */
    private function lookups(array $sections): void
    {
        $sectionCollection = collect($sections);

        $this->types = SectionType::query()
            ->with('group')
            ->whereIn('slug', $sectionCollection->pluck('section_type')->unique())
            ->get()
            ->keyBy('slug');

        $this->styleIds = Style::query()->pluck('id', 'slug');
        $this->colorIds = ColorBucket::query()->pluck('id', 'slug');
        $names = $sectionCollection->pluck('keywords')->flatten()->map(fn ($keyword) => Str::lower(trim((string) $keyword)))->filter()->unique();
        $this->keywordIds = $names->mapWithKeys(function (string $name) {
            $keyword = Keyword::query()->firstOrCreate(['slug' => Str::slug($name) ?: md5($name)], ['name' => $name, 'status' => KeywordStatus::Approved]);
            if ($keyword->status !== KeywordStatus::Approved) {
                $keyword->update(['status' => KeywordStatus::Approved]);
            }

            return [$name => $keyword->id];
        });
    }
}
