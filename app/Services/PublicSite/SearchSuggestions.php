<?php

/**
 * SearchSuggestions
 *
 * Builds what the global search dialog shows (spec 005): the grouped
 * suggestions while a person types, and the browse view when the field is
 * empty. Every count respects the filters already picked, so a suggestion
 * never leads to an empty list.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. GROUPS     - the filter types, in the order the dialog lists them
 * 2. suggest()  - groups for a typed word, or every value of one type
 * 3. browse()   - the empty-field view: websites, industries, pills
 * 4. textRow()  - "Screenshots that say ..." with its page count
 * 5. matches()  - values whose name contains the word, best first
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters - counts and the word search
 * @see App\Http\Controllers\PublicSite\SearchController
 * @see resources/js/components/public/global-search/search-dialog.tsx
 */

namespace App\Services\PublicSite;

use App\Http\Presenters\PageCardPresenter;
use App\Models\Website;
use Illuminate\Support\Str;

class SearchSuggestions
{
    // ──────────────────────────────────────────────
    // 1. GROUPS
    // ──────────────────────────────────────────────
    // Key = the query parameter the filter uses on /pages. The React side
    // has the same list with one icon per key (filter-icon.tsx).
    public const GROUPS = [
        'site' => 'Websites',
        'section' => 'Section types',
        'type' => 'Page types',
        'industry' => 'Industries',
        'color' => 'Colors',
        'style' => 'Styles',
        'font' => 'Fonts',
        'keyword' => 'Keywords',
    ];

    // How many values a group shows while typing, and when one type is
    // picked in the left rail with nothing typed.
    private const PER_GROUP = 4;

    private const PER_SCOPE = 60;

    public function __construct(private readonly BrowseFilters $filters) {}

    // ──────────────────────────────────────────────
    // 2. suggest()
    // ──────────────────────────────────────────────
    // `$scope` limits the list to one filter type (the left rail). The
    // words row only shows when searching everything.
    /** @return list<array{key: string, title: string, items: list<array<string, mixed>>}> */
    public function suggest(string $word, ?string $scope): array
    {
        $options = $this->filters->searchOptions();
        $picked = $this->filters->active();
        $groups = [];

        if ($word !== '' && $scope === null) {
            $groups[] = ['key' => 'text', 'title' => 'Words in screenshots', 'items' => [$this->textRow($word)]];
        }

        foreach (self::GROUPS as $key => $title) {
            if ($scope !== null && $scope !== $key) {
                continue;
            }

            $pickedSlugs = array_column($picked[$key] ?? [], 'slug');
            $values = array_filter($options[$key], fn (array $value) => ! in_array($value['slug'], $pickedSlugs, true));
            $items = $this->matches($values, $word, $key, $scope !== null ? self::PER_SCOPE : self::PER_GROUP);

            if ($items !== []) {
                $groups[] = ['key' => $key, 'title' => $title, 'items' => $items];
            }
        }

        return $groups;
    }

    // ──────────────────────────────────────────────
    // 3. browse()
    // ──────────────────────────────────────────────
    // The view before anything is typed, like Mobbin: website tiles,
    // the parent industries, then pills for the smaller lists. Values are
    // sorted by count, so the busiest ones come first.
    /** @return array<string, mixed> */
    public function browse(): array
    {
        $options = $this->unpicked($this->filters->searchOptions());
        $top = function (array $values, int $limit): array {
            usort($values, fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: strcmp($a['name'], $b['name']));

            return array_slice($values, 0, $limit);
        };

        $sites = $top($options['site'], 12);
        $websites = Website::query()->whereIn('slug', array_column($sites, 'slug'))->get()->keyBy('slug');

        return [
            'websites' => array_map(fn (array $site) => [
                'slug' => $site['slug'],
                'name' => $site['name'],
                'icon' => isset($websites[$site['slug']]) ? PageCardPresenter::icon($websites[$site['slug']]) : null,
                'count' => $site['count'],
            ], $sites),
            'industries' => $top(array_values(array_filter($options['industry'], fn (array $value) => ($value['parent'] ?? false) === true)), 8),
            'pills' => array_values(array_filter([
                ['key' => 'section', 'title' => 'Section types', 'items' => $top($options['section'], 14)],
                ['key' => 'color', 'title' => 'Colors', 'items' => $top($options['color'], 12)],
                ['key' => 'style', 'title' => 'Styles', 'items' => $top($options['style'], 14)],
                ['key' => 'font', 'title' => 'Fonts', 'items' => $top($options['font'], 12)],
                ['key' => 'type', 'title' => 'Page types', 'items' => $top($options['type'], 14)],
            ], fn (array $group) => $group['items'] !== [])),
        ];
    }

    // Drops values already picked as pills, so the browse view only
    // offers what would narrow the list further.
    /**
     * @param  array<string, array<int, array<string, mixed>>>  $options
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function unpicked(array $options): array
    {
        $picked = $this->filters->active();

        foreach ($options as $key => $values) {
            $slugs = array_column($picked[$key] ?? [], 'slug');
            $options[$key] = array_values(array_filter($values, fn (array $value) => ! in_array($value['slug'], $slugs, true)));
        }

        return $options;
    }

    // ──────────────────────────────────────────────
    // 4. textRow()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function textRow(string $word): array
    {
        $count = $this->filters->applySearch($this->filters->apply($this->filters->baseQuery()), $word)->count();

        return ['type' => 'text', 'value' => $word, 'label' => $word, 'sub' => 'Words in the screenshot and its page copy', 'count' => $count, 'swatch' => null];
    }

    // ──────────────────────────────────────────────
    // 5. matches()
    // ──────────────────────────────────────────────
    // A name that starts with the word beats one that has it at a word
    // start ("Pricing" before "Plan pricing"), which beats one that has it
    // anywhere, which beats an industry found by its parent's name. Ties
    // go to the bigger count.
    /**
     * @param  array<int, array<string, mixed>>  $values
     * @return list<array<string, mixed>>
     */
    private function matches(array $values, string $word, string $type, int $limit): array
    {
        $needle = Str::lower($word);
        $scored = [];

        foreach ($values as $value) {
            $name = Str::lower((string) $value['name']);
            $at = $needle === '' ? 0 : mb_strpos($name, $needle);

            // An industry also matches on its parent ("saas" finds
            // Developer tools under "SaaS and software"), ranked last so
            // the parent's own "All of ..." row stays on top.
            $groupMatches = $type === 'industry'
                && is_string($value['group'] ?? null)
                && str_contains(Str::lower($value['group']), $needle);

            if ($at === false && ! $groupMatches) {
                continue;
            }

            $rank = match (true) {
                $at === false => 3,
                $at === 0 => 0,
                str_contains($name, ' '.$needle) => 1,
                default => 2,
            };
            $scored[] = [$rank, $value];
        }

        usort($scored, fn (array $a, array $b) => $a[0] <=> $b[0] ?: $b[1]['count'] <=> $a[1]['count']);

        return array_map(fn (array $pair) => [
            'type' => $type,
            'value' => $pair[1]['slug'],
            'label' => $pair[1]['name'],
            'sub' => $this->sub($type, $pair[1]),
            'count' => $pair[1]['count'],
            'swatch' => $pair[1]['swatch'] ?? null,
        ], array_slice($scored, 0, $limit));
    }

    // The small grey line under a suggestion: the parent group, the
    // website's domain, or "All of ..." for a parent industry.
    /** @param array<string, mixed> $value */
    private function sub(string $type, array $value): ?string
    {
        return match (true) {
            $type === 'industry' && ($value['parent'] ?? false) => "All of {$value['name']}",
            $type === 'site' => $value['group'] ?? null,
            ($value['group'] ?? null) !== null && $value['group'] !== $value['name'] => "in {$value['group']}",
            default => null,
        };
    }
}
