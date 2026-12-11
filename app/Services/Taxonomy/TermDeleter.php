<?php

/**
 * TermDeleter
 *
 * Deletes a category value (page type, industry, section type, style,
 * keyword) safely. Pages, websites and sections that use it are moved to a
 * replacement first, so nothing is left pointing at a value that no longer
 * exists, and nothing is left untagged by accident.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. usageCount()       - how many rows use this value
 * 2. needsReplacement() - must the editor pick a replacement before deleting
 * 3. refusal()          - why this value cannot be deleted at all, or null
 * 4. delete()           - move every use to the replacement, then delete
 * 5. move*()            - one mover per category
 * ---------------------------------------------------------
 *
 * Used by: App\Filament\Actions\DeleteTermAction
 *
 * @see App\Support\Taxonomy\ProtectedSlugs - values code needs, never deleted
 */

namespace App\Services\Taxonomy;

use App\Exceptions\TaxonomyTermException;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Models\Style;
use App\Models\Website;
use App\Support\Taxonomy\ProtectedSlugs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TermDeleter
{
    // ──────────────────────────────────────────────
    // 1. usageCount()
    // ──────────────────────────────────────────────
    // Shown in the delete dialog ("Used by 12 sections") so the editor knows
    // what a delete touches before they confirm.
    public function usageCount(Model $term): int
    {
        return match (true) {
            $term instanceof PageType => $term->pages()->count(),
            $term instanceof Industry => Website::query()
                ->where('industry_id', $term->id)
                ->orWhere('secondary_industry_id', $term->id)
                ->count(),
            $term instanceof SectionType => $term->sections()->count(),
            $term instanceof Style => $term->sections()->count()
                + DB::table('style_website')->where('style_id', $term->id)->count(),
            $term instanceof Keyword => $term->sections()->count(),
            $term instanceof SectionTypeGroup => $term->types()->count(),
            default => 0,
        };
    }

    // ──────────────────────────────────────────────
    // 2. needsReplacement()
    // ──────────────────────────────────────────────
    // A section must always have a type (the column is not nullable), so a
    // used section type needs a replacement. Other categories may be left
    // empty: a page without a type or a website without an industry is
    // valid, it just shows up again in review.
    public function needsReplacement(Model $term): bool
    {
        return $term instanceof SectionType && $this->usageCount($term) > 0;
    }

    // ──────────────────────────────────────────────
    // 3. refusal()
    // ──────────────────────────────────────────────
    // A plain-English reason the value cannot be deleted, or null when it
    // can. The delete dialog shows this instead of a confirm button.
    public function refusal(Model $term): ?string
    {
        if (ProtectedSlugs::isProtected($term)) {
            return 'The capture station uses this value, so it cannot be deleted. You can rename it.';
        }

        if ($term instanceof Industry && $term->children()->exists()) {
            return 'This group still has industries in it. Move or delete them first.';
        }

        if ($term instanceof SectionTypeGroup && $term->types()->exists()) {
            return 'This group still has section types in it. Move or delete them first.';
        }

        return null;
    }

    // ──────────────────────────────────────────────
    // 4. delete()
    // ──────────────────────────────────────────────
    // One transaction: either every use moves and the value is deleted, or
    // nothing changes. A replacement of another category, or the value
    // itself, is refused.
    public function delete(Model $term, ?Model $replacement = null): void
    {
        $reason = $this->refusal($term);
        if ($reason !== null) {
            throw new TaxonomyTermException($reason);
        }

        if ($replacement !== null && ($replacement::class !== $term::class || $replacement->getKey() === $term->getKey())) {
            throw new TaxonomyTermException('Pick a different value of the same kind as the replacement.');
        }

        if ($replacement === null && $this->needsReplacement($term)) {
            throw new TaxonomyTermException('Sections use this type. Pick a type to move them to.');
        }

        DB::transaction(function () use ($term, $replacement) {
            match (true) {
                $term instanceof PageType => $this->movePageType($term, $replacement),
                $term instanceof Industry => $this->moveIndustry($term, $replacement),
                $term instanceof SectionType => $this->moveSectionType($term, $replacement),
                $term instanceof Style => $this->moveStyle($term, $replacement),
                $term instanceof Keyword => $this->moveKeyword($term, $replacement),
                default => null,
            };

            $term->delete();
        });
    }

    // ──────────────────────────────────────────────
    // 5. move*()
    // ──────────────────────────────────────────────
    // Without a replacement, page types and industries are cleared (the
    // columns are nullable); pivot rows for styles and keywords go with the
    // value through their foreign keys.
    private function movePageType(PageType $term, ?Model $replacement): void
    {
        $term->pages()->update(['page_type_id' => $replacement?->getKey()]);
    }

    // A website keeps one main and one secondary industry. When the
    // replacement is already its other industry, the slot is emptied so the
    // same industry is not listed twice.
    private function moveIndustry(Industry $term, ?Model $replacement): void
    {
        $newId = $replacement?->getKey();

        Website::query()->where('industry_id', $term->id)
            ->where(fn ($query) => $query->whereNull('secondary_industry_id')->orWhere('secondary_industry_id', '!=', $newId))
            ->update(['industry_id' => $newId]);
        Website::query()->where('industry_id', $term->id)->update(['industry_id' => null]);

        Website::query()->where('secondary_industry_id', $term->id)
            ->where(fn ($query) => $query->whereNull('industry_id')->orWhere('industry_id', '!=', $newId))
            ->update(['secondary_industry_id' => $newId]);
        Website::query()->where('secondary_industry_id', $term->id)->update(['secondary_industry_id' => null]);
    }

    // The AI's original suggestion is kept in ai_suggestions by id. It is
    // pointed at the replacement too, so the review screen and the learning
    // log never look up a type that is gone.
    private function moveSectionType(SectionType $term, ?Model $replacement): void
    {
        if ($replacement === null) {
            return;
        }

        $newId = (int) $replacement->getKey();
        $term->sections()->update(['section_type_id' => $newId]);

        Section::query()->whereNotNull('ai_suggestions')->chunkById(500, function ($sections) use ($term, $newId) {
            foreach ($sections as $section) {
                $suggestions = $section->ai_suggestions;
                if (is_array($suggestions) && (int) ($suggestions['section_type_id'] ?? 0) === $term->id) {
                    $suggestions['section_type_id'] = $newId;
                    $section->ai_suggestions = $suggestions;
                    $section->saveQuietly();
                }
            }
        });
    }

    private function moveStyle(Style $term, ?Model $replacement): void
    {
        $this->movePivot('section_style', 'style_id', 'section_id', $term->id, $replacement?->getKey());
        $this->movePivot('style_website', 'style_id', 'website_id', $term->id, $replacement?->getKey());
    }

    private function moveKeyword(Keyword $term, ?Model $replacement): void
    {
        $this->movePivot('keyword_section', 'keyword_id', 'section_id', $term->id, $replacement?->getKey());
    }

    // Copies the old value's links to the replacement, skipping rows that
    // already have it (the pivot's primary key would refuse a duplicate).
    // The old rows go when the value is deleted (cascade).
    private function movePivot(string $table, string $termColumn, string $ownerColumn, int $oldId, mixed $newId): void
    {
        if ($newId === null) {
            return;
        }

        $owners = DB::table($table)->where($termColumn, $oldId)->pluck($ownerColumn);
        foreach ($owners->chunk(500) as $chunk) {
            DB::table($table)->insertOrIgnore($chunk->map(fn ($ownerId) => [
                $termColumn => $newId,
                $ownerColumn => $ownerId,
            ])->values()->all());
        }
    }
}
