<?php

/**
 * PageMarkdown
 *
 * The Markdown twin of a public page (/sites/{website}/{page}.md, spec
 * 011, US5, FR-022). AI answer engines and agents read clean text far
 * better than a React page full of screenshots, and a twin with links
 * back gets UI Garage cited.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()     - the whole document
 * 2. facts()     - site, type, industry, styles, fonts, colours
 * 3. sections()  - one line per visible section, with its anchor
 * 4. line()      - one "- **Label:** value" line, skipped when empty
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\PageMarkdownController
 * @see App\Http\Presenters\PageDetailPresenter::summary() - the TLDR
 */

namespace App\Services\AiSearch;

use App\Enums\ColorBucketKind;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PageDetailPresenter;
use App\Models\ColorBucket;
use App\Models\Page;
use App\Models\Section;
use App\Models\Style;
use App\Support\PageTitle;

class PageMarkdown
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    public function build(Page $page): string
    {
        $page->loadMissing(['website.industry', 'website.styles', 'pageType', 'fonts', 'sections.sectionType', 'sections.colorBuckets']);
        $url = PageCardPresenter::url($page);

        $lines = [
            '# '.PageTitle::display($page),
            '',
            '> '.PageDetailPresenter::summary($page),
            '',
            ...$this->facts($page, $url),
            '',
            '## Sections',
            '',
            ...$this->sections($page, $url),
            '',
            '---',
            '',
            "Source: UI Garage, {$url}. Screenshots, measured styles and a free \"Copy prompt\" for every section are on that page.",
        ];

        return implode("\n", $lines)."\n";
    }

    // ──────────────────────────────────────────────
    // 2. facts()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    private function facts(Page $page, string $url): array
    {
        $website = $page->website;
        $colors = $page->visibleSections()
            ->flatMap(fn (Section $section) => $section->colorBuckets)
            ->filter(fn (ColorBucket $bucket) => $bucket->kind === ColorBucketKind::Hue)
            ->unique('id')
            ->pluck('name')
            ->all();

        return array_values(array_filter([
            $this->line('Website', "[{$website->name}](".route('sites.show', $website).") ({$website->domain})"),
            $this->line('Live page', $page->url),
            $this->line('Page type', $page->pageType?->name),
            $this->line('Industry', $website->industry?->name),
            $this->line('Styles', $website->styles->map(fn (Style $style) => $style->name)->implode(', ')),
            $this->line('Fonts', $page->fonts->where('is_system', false)->pluck('name')->implode(', ')),
            $this->line('Colours', implode(', ', $colors)),
            $this->line('On UI Garage', $url),
        ]));
    }

    // ──────────────────────────────────────────────
    // 3. sections()
    // ──────────────────────────────────────────────
    // "- [Pricing table: Plans](url#plans): short description"
    /** @return list<string> */
    private function sections(Page $page, string $url): array
    {
        return array_values($page->visibleSections()
            ->map(function (Section $section) use ($url) {
                $type = $section->sectionType->name;
                $label = $section->title && $section->title !== $type ? "{$type}: {$section->title}" : $type;
                $label = str_replace(['[', ']'], '', $label);
                $description = trim((string) $section->description);

                return "- [{$label}]({$url}#{$section->slug})".($description !== '' ? ": {$description}" : '');
            })
            ->all());
    }

    // ──────────────────────────────────────────────
    // 4. line()
    // ──────────────────────────────────────────────
    private function line(string $label, ?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : "- **{$label}:** {$value}";
    }
}
