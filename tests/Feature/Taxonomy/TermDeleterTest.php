<?php

/**
 * TermDeleterTest
 *
 * Deleting a category value moves everything that uses it to a
 * replacement (or clears it where that is allowed), in one go, and refuses
 * values the station needs or groups that still hold values.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Page types    - move, clear, protected
 * 2. Section types - replacement required, ai_suggestions follow
 * 3. Industries    - main and secondary slot, groups with children
 * 4. Styles and keywords - pivot rows merge without duplicates
 * 5. Guards        - wrong kind of replacement
 * ---------------------------------------------------------
 *
 * @see App\Services\Taxonomy\TermDeleter
 */

namespace Tests\Feature\Taxonomy;

use App\Exceptions\TaxonomyTermException;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Models\Style;
use App\Models\Website;
use App\Services\Taxonomy\TermDeleter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TermDeleterTest extends TestCase
{
    use RefreshDatabase;

    private function deleter(): TermDeleter
    {
        return app(TermDeleter::class);
    }

    // ──────────────────────────────────────────────
    // 1. Page types
    // ──────────────────────────────────────────────
    public function test_deleting_a_page_type_moves_its_pages_to_the_replacement(): void
    {
        // Arrange
        $old = PageType::factory()->create(['slug' => 'old-type']);
        $new = PageType::factory()->create(['slug' => 'new-type']);
        $page = Page::factory()->create(['page_type_id' => $old->id]);

        // Act
        $this->deleter()->delete($old, $new);

        // Assert
        $this->assertModelMissing($old);
        $this->assertSame($new->id, $page->fresh()->page_type_id);
    }

    public function test_deleting_a_page_type_without_replacement_clears_it(): void
    {
        // Arrange
        $old = PageType::factory()->create(['slug' => 'old-type']);
        $page = Page::factory()->create(['page_type_id' => $old->id]);

        // Act
        $this->deleter()->delete($old);

        // Assert
        $this->assertNull($page->fresh()->page_type_id);
    }

    public function test_page_types_the_station_sends_cannot_be_deleted(): void
    {
        // Arrange
        $pricing = PageType::factory()->create(['slug' => 'pricing']);

        // Act + Assert
        $this->assertNotNull($this->deleter()->refusal($pricing));
        $this->expectException(TaxonomyTermException::class);
        $this->deleter()->delete($pricing);
    }

    // ──────────────────────────────────────────────
    // 2. Section types
    // ──────────────────────────────────────────────
    public function test_a_used_section_type_needs_a_replacement(): void
    {
        // Arrange
        $old = SectionType::factory()->create(['slug' => 'mega-menu']);
        Section::factory()->create(['section_type_id' => $old->id]);

        // Act + Assert
        $this->assertTrue($this->deleter()->needsReplacement($old));
        $this->expectException(TaxonomyTermException::class);
        $this->deleter()->delete($old);
    }

    public function test_deleting_a_section_type_moves_sections_and_ai_suggestions(): void
    {
        // Arrange
        $old = SectionType::factory()->create(['slug' => 'mega-menu']);
        $new = SectionType::factory()->create(['slug' => 'dropdown-menu']);
        $section = Section::factory()->create([
            'section_type_id' => $old->id,
            'ai_suggestions' => ['section_type_id' => $old->id, 'title' => 'Menu'],
        ]);

        // Act
        $this->deleter()->delete($old, $new);

        // Assert
        $section->refresh();
        $this->assertModelMissing($old);
        $this->assertSame($new->id, $section->section_type_id);
        $this->assertSame($new->id, $section->ai_suggestions['section_type_id']);
        $this->assertSame('Menu', $section->ai_suggestions['title']);
    }

    public function test_a_section_type_group_with_types_cannot_be_deleted(): void
    {
        // Arrange
        $group = SectionTypeGroup::factory()->create();
        SectionType::factory()->create(['section_type_group_id' => $group->id, 'slug' => 'mega-menu']);

        // Act + Assert
        $this->assertNotNull($this->deleter()->refusal($group));
        $this->expectException(TaxonomyTermException::class);
        $this->deleter()->delete($group);
    }

    // ──────────────────────────────────────────────
    // 3. Industries
    // ──────────────────────────────────────────────
    public function test_deleting_an_industry_moves_main_and_secondary_slots(): void
    {
        // Arrange - one site uses it as main, one as secondary, and one
        // already has the replacement as its other industry
        $group = Industry::factory()->create();
        $old = Industry::factory()->create(['parent_id' => $group->id]);
        $new = Industry::factory()->create(['parent_id' => $group->id]);
        $main = Website::factory()->create(['industry_id' => $old->id]);
        $secondary = Website::factory()->create(['secondary_industry_id' => $old->id]);
        $both = Website::factory()->create(['industry_id' => $new->id, 'secondary_industry_id' => $old->id]);

        // Act
        $this->deleter()->delete($old, $new);

        // Assert - no website lists the same industry twice
        $this->assertSame($new->id, $main->fresh()->industry_id);
        $this->assertSame($new->id, $secondary->fresh()->secondary_industry_id);
        $this->assertSame($new->id, $both->fresh()->industry_id);
        $this->assertNull($both->fresh()->secondary_industry_id);
    }

    public function test_an_industry_group_with_industries_cannot_be_deleted(): void
    {
        // Arrange
        $group = Industry::factory()->create();
        Industry::factory()->create(['parent_id' => $group->id]);

        // Act + Assert
        $this->expectException(TaxonomyTermException::class);
        $this->deleter()->delete($group);
    }

    // ──────────────────────────────────────────────
    // 4. Styles and keywords
    // ──────────────────────────────────────────────
    public function test_deleting_a_style_merges_its_tags_into_the_replacement(): void
    {
        // Arrange - one section already has both styles
        $old = Style::factory()->create();
        $new = Style::factory()->create();
        $onlyOld = Section::factory()->create();
        $bothStyles = Section::factory()->create();
        $website = Website::factory()->create();
        $onlyOld->styles()->attach($old);
        $bothStyles->styles()->attach([$old->id, $new->id]);
        DB::table('style_website')->insert(['style_id' => $old->id, 'website_id' => $website->id]);

        // Act
        $this->deleter()->delete($old, $new);

        // Assert
        $this->assertSame([$new->id], $onlyOld->styles()->pluck('styles.id')->all());
        $this->assertSame([$new->id], $bothStyles->styles()->pluck('styles.id')->all());
        $this->assertTrue(DB::table('style_website')->where(['style_id' => $new->id, 'website_id' => $website->id])->exists());
        $this->assertFalse(DB::table('section_style')->where('style_id', $old->id)->exists());
    }

    public function test_deleting_a_keyword_merges_it_into_another(): void
    {
        // Arrange
        $old = Keyword::factory()->create(['name' => 'Gradients', 'slug' => 'gradients']);
        $new = Keyword::factory()->create(['name' => 'Gradient', 'slug' => 'gradient']);
        $section = Section::factory()->create();
        $section->keywords()->attach($old);

        // Act
        $this->deleter()->delete($old, $new);

        // Assert
        $this->assertModelMissing($old);
        $this->assertSame([$new->id], $section->keywords()->pluck('keywords.id')->all());
    }

    // ──────────────────────────────────────────────
    // 5. Guards
    // ──────────────────────────────────────────────
    public function test_a_replacement_of_another_kind_is_refused(): void
    {
        // Arrange
        $style = Style::factory()->create();
        $keyword = Keyword::factory()->create();

        // Act + Assert
        $this->expectException(TaxonomyTermException::class);
        $this->deleter()->delete($style, $keyword);
    }
}
