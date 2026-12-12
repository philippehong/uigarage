<?php

/**
 * Font
 *
 * One font family, stored once with its normalised name and where its
 * files come from (spec 006). Linked to the pages that use it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes  - fillable, casts
 * 2. Relations   - pages() with role, weights and uses
 * 3. findOrMake()- one row per normalised name; a known source wins
 * 4. categoryLabel(), inFilterOrder() - spec 012 categories for menus and pages
 * ---------------------------------------------------------
 *
 * @see App\Support\Fonts\FontName - how names are normalised
 */

namespace App\Models;

use App\Support\Fonts\FontCategory;
use App\Support\Fonts\FontName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $source
 * @property string|null $source_url
 * @property bool $is_system
 * @property string|null $category sans-serif, serif, slab-serif, monospace, script, display
 * @property string|null $subcategory Geometric, Didone, Handwritten...
 * @property string|null $category_source editor, google, name, ai, css (FontCategory::SOURCES)
 */
#[Fillable(['name', 'slug', 'source', 'source_url', 'is_system', 'category', 'subcategory', 'category_source'])]
class Font extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    public const SOURCES = ['google', 'adobe', 'fontshare', 'bunny', 'self_hosted', 'system', 'unknown'];

    public const ROLES = ['heading', 'body', 'button', 'code', 'other'];

    // How each source is named on the site (filters, font pages).
    public const SOURCE_LABELS = [
        'google' => 'Google Fonts',
        'adobe' => 'Adobe Fonts',
        'fontshare' => 'Fontshare',
        'bunny' => 'Bunny Fonts',
        'self_hosted' => 'Self-hosted',
        'system' => 'System fonts',
        'unknown' => 'Other',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsToMany<Page, $this> */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class)->withPivot(['role', 'weights', 'uses', 'file_host', 'is_uncertain']);
    }

    // ──────────────────────────────────────────────
    // 3. findOrMake()
    // ──────────────────────────────────────────────
    // A later capture can only improve the source: "unknown" (from a
    // backfill) is replaced by a real one, a real one is never undone.
    public static function findOrMake(string $name, string $source = 'unknown'): self
    {
        $slug = FontName::slug($name);
        $isSystem = FontName::isSystem($name);
        $source = $isSystem ? 'system' : $source;

        $font = self::query()->firstOrCreate(['slug' => $slug], [
            'name' => $name,
            'source' => $source,
            'source_url' => self::sourceUrl($name, $source),
            'is_system' => $isSystem,
        ]);

        if ($font->source === 'unknown' && $source !== 'unknown') {
            $font->update(['source' => $source, 'source_url' => self::sourceUrl($name, $source)]);
        }

        return $font;
    }

    // Google Fonts has a public page per family; other sources do not
    // have a predictable one, so they stay empty (research R2).
    private static function sourceUrl(string $name, string $source): ?string
    {
        return $source === 'google' ? 'https://fonts.google.com/specimen/'.str_replace(' ', '+', $name) : null;
    }

    // ──────────────────────────────────────────────
    // 4. categoryLabel(), inFilterOrder()
    // ──────────────────────────────────────────────
    // A font the rules and AI could not place yet reads "Other".
    public function categoryLabel(): string
    {
        return FontCategory::label($this->category) ?? 'Other';
    }

    // Menus group consecutive fonts with the same label, so fonts arrive
    // category by category (FontCategory::CATEGORIES order), A to Z inside.
    /**
     * @param  Collection<int, Font>  $fonts
     * @return Collection<int, Font>
     */
    public static function inFilterOrder(Collection $fonts): Collection
    {
        $order = array_flip(array_keys(FontCategory::CATEGORIES));

        return $fonts
            ->sortBy([
                fn (Font $a, Font $b) => ($order[$a->category ?? ''] ?? 99) <=> ($order[$b->category ?? ''] ?? 99),
                fn (Font $a, Font $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();
    }
}
