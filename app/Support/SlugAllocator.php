<?php

/**
 * SlugAllocator
 *
 * Finds a free slug for a website, a page or a section. Slugs are public
 * URLs, so they are short, readable and never reused inside their scope.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. forWebsite()  - unique across all websites ("linear", "linear-2")
 * 2. forPagePath() - from the URL path, unique per website ("home", "pricing")
 * 3. sequence()    - section slugs on one page ("features", "features-2")
 * 4. firstFree()   - shared "-2, -3" loop
 * ---------------------------------------------------------
 *
 * @see PRD section 6 "Slug rules"
 */

namespace App\Support;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Support\Str;

class SlugAllocator
{
    // ──────────────────────────────────────────────
    // 1. forWebsite()
    // ──────────────────────────────────────────────
    public static function forWebsite(string $name): string
    {
        $base = Str::slug($name) ?: 'site';

        return self::firstFree($base, fn (string $slug) => Website::query()->where('slug', $slug)->exists());
    }

    // ──────────────────────────────────────────────
    // 2. forPagePath()
    // ──────────────────────────────────────────────
    // "/" is the home page. "/pricing/teams" becomes "pricing-teams", so the
    // public URL stays one level deep: /sites/stripe/pricing-teams.
    public static function forPagePath(int $websiteId, string $path, ?int $ignorePageId = null): string
    {
        $trimmed = trim($path, '/');
        $base = $trimmed === '' ? 'home' : (Str::slug(str_replace('/', ' ', $trimmed)) ?: 'page');

        return self::firstFree($base, fn (string $slug) => Page::query()
            ->where('website_id', $websiteId)
            ->where('slug', $slug)
            ->when($ignorePageId, fn ($query) => $query->whereKeyNot($ignorePageId))
            ->exists());
    }

    // ──────────────────────────────────────────────
    // 3. sequence()
    // ──────────────────────────────────────────────
    // Section slugs are built in memory for a whole page at once, because
    // the page's sections are replaced together.
    /**
     * @param  list<string>  $baseSlugs  one per section, in page order
     * @return list<string>
     */
    public static function sequence(array $baseSlugs): array
    {
        $taken = [];
        $result = [];

        foreach ($baseSlugs as $base) {
            $slug = self::firstFree($base, fn (string $candidate) => isset($taken[$candidate]));
            $taken[$slug] = true;
            $result[] = $slug;
        }

        return $result;
    }

    // ──────────────────────────────────────────────
    // 4. firstFree()
    // ──────────────────────────────────────────────
    /**
     * @param  callable(string): bool  $isTaken
     */
    private static function firstFree(string $base, callable $isTaken): string
    {
        $slug = $base;
        $counter = 2;

        while ($isTaken($slug)) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
