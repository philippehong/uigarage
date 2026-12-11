<?php

/**
 * StyleGuideBuilder
 *
 * Builds a website's style guide (spec 006, US1) from its publicly
 * visible pages: desktop sections that are not hidden, plus the fonts
 * recorded for those pages. Saves JSON version 1 and the specimens, or
 * removes the guide when nothing is published. Editors' fixes
 * (websites.style_guide_edits) are applied on top; raw_data keeps the
 * unedited guide.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()      - gather, run every rule, save (or delete)
 * 2. sections()   - the visible desktop sections of published pages
 * 3. fonts()      - font list from font_page, heading fonts first
 * 4. data()       - the JSON document (contracts/style-guide-json.md)
 * 5. delete()     - remove the guide and its specimens
 * ---------------------------------------------------------
 *
 * @see App\Jobs\BuildStyleGuideJob - runs it
 * @see App\Services\StyleGuides\StyleGuideEdits - the editors' fixes
 * @see specs/006-site-style-guide/contracts/style-guide-json.md
 */

namespace App\Services\StyleGuides;

use App\Enums\Device;
use App\Models\Section;
use App\Models\Website;
use App\Models\WebsiteStyleGuide;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StyleGuideBuilder
{
    public const VERSION = 1;

    public function __construct(
        private readonly TypeScale $typeScale,
        private readonly ColorRoles $colorRoles,
        private readonly SpacingScale $spacingScale,
        private readonly ButtonStyles $buttonStyles,
        private readonly StyleSummary $summary,
        private readonly SpecimenCutter $specimens,
        private readonly StyleGuideEdits $edits,
    ) {}

    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    public function build(Website $website): ?WebsiteStyleGuide
    {
        $sections = $this->sections($website);
        if ($sections->isEmpty()) {
            $this->delete($website);

            return null;
        }

        $sample = new StyleSample;
        foreach ($sections as $section) {
            $sample->addSection($section);
        }

        // Specimens are cut before the JSON is written, so the JSON never
        // names a file that is not there yet.
        $typeScale = $this->typeScale->build($sample->textNodes);
        $paths = $this->specimens->cut($website, $typeScale, $sections->keyBy('id'));
        $disk = Storage::disk(config('uigarage.publishing.public_disk'));
        $version = now()->timestamp;
        $typeScale = array_map(function (array $role) use ($paths, $disk, $version) {
            unset($role['specimen_from']);
            $role['specimen'] = isset($paths[$role['role']]) ? $disk->url($paths[$role['role']]).'?v='.$version : null;

            return $role;
        }, $typeScale);

        $raw = $this->data($website, $sample, $typeScale);

        // Editors' fixes live on the website, so every rebuild applies
        // them again. raw_data keeps what was measured, for the admin.
        return WebsiteStyleGuide::query()->updateOrCreate(
            ['website_id' => $website->id],
            [
                'version' => self::VERSION,
                'raw_data' => $raw,
                'data' => $this->edits->apply($raw, $website->style_guide_edits),
                'page_count' => count($sample->pageIds),
                'section_count' => $sample->sectionCount,
                'built_at' => now(),
            ],
        );
    }

    // ──────────────────────────────────────────────
    // 2. sections()
    // ──────────────────────────────────────────────
    // Desktop only: the guide describes one layout, and desktop has the
    // full type scale. Hidden (rejected) sections never count.
    /** @return EloquentCollection<int, Section> */
    public function sections(Website $website): EloquentCollection
    {
        return Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn ($page) => $page->publiclyVisible()->where('website_id', $website->id))
            ->with(['page.captures'])
            ->orderBy('page_id')
            ->orderBy('position')
            ->get()
            ->filter(fn (Section $section) => $section->box(Device::Desktop) !== null)
            ->values();
    }

    // ──────────────────────────────────────────────
    // 3. fonts()
    // ──────────────────────────────────────────────
    // Merged across pages: roles and weights add up, file hosts are
    // never sent (contract rule).
    /**
     * @param  list<int>  $pageIds
     * @return list<array{name: string, slug: string, source: string, source_url: string|null, roles: list<string>, weights: list<int>}>
     */
    private function fonts(array $pageIds): array
    {
        $rows = DB::table('font_page')
            ->join('fonts', 'fonts.id', '=', 'font_page.font_id')
            ->whereIn('font_page.page_id', $pageIds)
            ->get(['fonts.name', 'fonts.slug', 'fonts.source', 'fonts.source_url', 'fonts.is_system', 'font_page.role', 'font_page.weights', 'font_page.uses']);

        $fonts = [];
        foreach ($rows as $row) {
            $font = $fonts[$row->slug] ?? [
                'name' => $row->name,
                'slug' => $row->slug,
                'source' => $row->source,
                'source_url' => $row->source_url,
                'roles' => [],
                'weights' => [],
                'uses' => 0,
                'is_system' => (bool) $row->is_system,
            ];
            $font['roles'][] = $row->role;
            $font['weights'] = array_merge($font['weights'], array_map('intval', (array) json_decode((string) $row->weights, true)));
            $font['uses'] += (int) $row->uses;
            $fonts[$row->slug] = $font;
        }

        $order = ['heading' => 0, 'body' => 1, 'button' => 2, 'code' => 3, 'other' => 4];
        $list = array_map(function (array $font) use ($order) {
            $roles = array_values(array_unique($font['roles']));
            usort($roles, fn (string $a, string $b) => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
            $weights = array_values(array_unique($font['weights']));
            sort($weights);

            return [...$font, 'roles' => $roles, 'weights' => $weights];
        }, array_values($fonts));

        // System fonts last, then by the best role, then by use.
        usort($list, fn (array $a, array $b) => [$a['is_system'], $order[$a['roles'][0] ?? 'other'] ?? 9, -$a['uses']]
            <=> [$b['is_system'], $order[$b['roles'][0] ?? 'other'] ?? 9, -$b['uses']]);

        return array_map(fn (array $font) => [
            'name' => $font['name'],
            'slug' => $font['slug'],
            'source' => $font['source'],
            'source_url' => $font['source_url'],
            'roles' => $font['roles'],
            'weights' => $font['weights'],
        ], $list);
    }

    // ──────────────────────────────────────────────
    // 4. data()
    // ──────────────────────────────────────────────
    /**
     * @param  list<array<string, mixed>>  $typeScale
     * @return array<string, mixed>
     */
    private function data(Website $website, StyleSample $sample, array $typeScale): array
    {
        $colors = $this->colorRoles->build($sample);
        $buttons = $this->buttonStyles->build($sample->buttons);

        return [
            'version' => self::VERSION,
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => route('sites.show', $website),
            ],
            // Pages captured before the station read styles have no layout
            // tree. The page says how many, so an empty guide is explained.
            'built_from' => [
                'pages' => count($sample->pageIds),
                'sections' => $sample->sectionCount,
                'styled_pages' => count($sample->styledPageIds),
                'styled_sections' => $sample->styledSectionCount,
            ],
            'summary' => $this->summary->build($website->name, $typeScale, $colors, $buttons),
            'fonts' => $this->fonts(array_keys($sample->pageIds)),
            'type_scale' => $typeScale,
            'colors' => $colors,
            'spacing' => $this->spacingScale->spacing($sample->spacing),
            'radius' => $this->spacingScale->radius($sample->radii),
            'shadows' => $this->spacingScale->shadows($sample->shadows),
            'buttons' => $buttons,
        ];
    }

    // ──────────────────────────────────────────────
    // 5. delete()
    // ──────────────────────────────────────────────
    public function delete(Website $website): void
    {
        WebsiteStyleGuide::query()->where('website_id', $website->id)->delete();
        $this->specimens->clear($website);
    }
}
