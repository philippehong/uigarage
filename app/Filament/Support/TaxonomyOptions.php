<?php

/**
 * TaxonomyOptions
 *
 * Select options for the category lists, grouped by parent where the list
 * has two levels, so admin dropdowns read like the public filters.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sectionTypes() - section types grouped by their group
 * 2. industries()   - child industries grouped by parent
 *    searchIndustries() - same, filtered by child or parent name
 * 3. styles()       - flat style list
 * 4. pageTypes()    - flat page type list
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder - where the lists come from
 */

namespace App\Filament\Support;

use App\Models\Industry;
use App\Models\PageType;
use App\Models\SectionTypeGroup;
use App\Models\Style;

class TaxonomyOptions
{
    // ──────────────────────────────────────────────
    // 1. sectionTypes()
    // ──────────────────────────────────────────────
    /** @return array<string, array<int, string>> */
    public static function sectionTypes(): array
    {
        return SectionTypeGroup::query()
            ->with(['types' => fn ($query) => $query->orderBy('position')])
            ->orderBy('position')
            ->get()
            ->mapWithKeys(fn (SectionTypeGroup $group) => [$group->name => $group->types->pluck('name', 'id')->all()])
            ->all();
    }

    // ──────────────────────────────────────────────
    // 2. industries()
    // ──────────────────────────────────────────────
    // Only child industries can be picked. A parent such as "Finance" is a
    // heading, the website gets the precise one such as "Payments".
    /** @return array<string, array<int, string>> */
    public static function industries(): array
    {
        return Industry::query()
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Industry $parent) => [$parent->name => $parent->children->pluck('name', 'id')->all()])
            ->all();
    }

    // Filament only searches option names, so typing a group name such as
    // "SaaS" or "Fintech" used to find nothing. Here a parent that matches
    // brings all its children, and a child that matches comes on its own.
    // Case does not matter. Used with ->getSearchResultsUsing().
    /** @return array<string, array<int, string>> */
    public static function searchIndustries(?string $search): array
    {
        $needle = mb_strtolower(trim((string) $search));
        $results = [];

        foreach (self::industries() as $parentName => $children) {
            $parentMatches = $needle === '' || str_contains(mb_strtolower($parentName), $needle);
            $matching = $parentMatches
                ? $children
                : array_filter($children, fn (string $childName) => str_contains(mb_strtolower($childName), $needle));

            if ($matching !== []) {
                $results[$parentName] = $matching;
            }
        }

        return $results;
    }

    // ──────────────────────────────────────────────
    // 3. styles()
    // ──────────────────────────────────────────────
    /** @return array<int, string> */
    public static function styles(): array
    {
        return Style::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    // ──────────────────────────────────────────────
    // 4. pageTypes()
    // ──────────────────────────────────────────────
    /** @return array<int, string> */
    public static function pageTypes(): array
    {
        return PageType::query()->orderBy('position')->pluck('name', 'id')->all();
    }
}
