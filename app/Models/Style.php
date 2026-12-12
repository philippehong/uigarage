<?php

/**
 * Style
 *
 * A visual style, such as Minimal or Brutalist. Sections and websites get 1 to 3.
 * Each style sits in one group (Mood, Era and movement, Technique, Layout)
 * so the Style filter reads as four short lists.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes  - fillable columns, GROUPS
 * 2. Relations   - sections()
 * 3. groupLabel(), groupOrder() - the group name and its place in the filter
 * 4. inFilterOrder()             - sort styles by group, then name
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder - loads the starting values
 */

namespace App\Models;

use Database\Factories\StyleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $group
 */
#[Fillable(['name', 'slug', 'position', 'group'])]
class Style extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<StyleFactory> */
    use HasFactory;

    // Group key => label, in the order the filter shows them.
    public const GROUPS = [
        'mood' => 'Mood',
        'era' => 'Era and movement',
        'technique' => 'Technique',
        'layout' => 'Layout',
    ];

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsToMany<Section, $this> */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class);
    }

    // ──────────────────────────────────────────────
    // 3. groupLabel()
    // ──────────────────────────────────────────────
    // A style an editor added without a group shows under "Other", so it
    // still appears in the filter.
    public function groupLabel(): string
    {
        return self::GROUPS[$this->group ?? ''] ?? 'Other';
    }

    /** Position of the group in GROUPS, for sorting (unknown groups last). */
    public function groupOrder(): int
    {
        $index = array_search($this->group, array_keys(self::GROUPS), true);

        return $index === false ? count(self::GROUPS) : $index;
    }

    // ──────────────────────────────────────────────
    // 4. inFilterOrder()
    // ──────────────────────────────────────────────
    // The filter menus group consecutive options with the same group, so
    // styles must arrive group by group, A to Z inside each group.
    /**
     * @param  Collection<int, Style>  $styles
     * @return Collection<int, Style>
     */
    public static function inFilterOrder(Collection $styles): Collection
    {
        return $styles
            ->sortBy([
                fn (Style $a, Style $b) => $a->groupOrder() <=> $b->groupOrder(),
                fn (Style $a, Style $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();
    }
}
