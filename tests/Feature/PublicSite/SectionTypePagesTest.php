<?php

/**
 * SectionTypePagesTest
 *
 * Spec 011, US7: /sections lists types with public examples, and
 * /sections/{type} shows them with a device switch, Copy prompt data,
 * links to the section inside its page, and the noindex rules.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()  - groups, counts, hidden and empty types left out
 * 2. show()   - cards, anchors, copy data, 404, noindex, device switch
 * 3. Sitemap  - section type pages from 3 sections
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Page;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SectionTypePagesTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    private function type(string $name = 'Pricing table', string $slug = 'pricing-table'): SectionType
    {
        $group = SectionTypeGroup::factory()->create(['name' => 'Commerce']);

        return SectionType::factory()->create(['name' => $name, 'slug' => $slug, 'section_type_group_id' => $group->id]);
    }

    /** Adds $count public sections of $type, each on its own public page. */
    private function examples(SectionType $type, int $count): void
    {
        foreach (range(1, $count) as $i) {
            $this->publishedSection($this->publishedPage(), ['section_type_id' => $type->id]);
        }
    }

    // ──────────────────────────────────────────────
    // 1. index()
    // ──────────────────────────────────────────────
    public function test_the_index_groups_types_with_public_examples(): void
    {
        $pricing = $this->type();
        $this->examples($pricing, 2);
        $unused = SectionType::factory()->create(['section_type_group_id' => $pricing->section_type_group_id]);
        $this->publishedSection($this->publishedPage(), ['section_type_id' => $unused->id, 'is_hidden' => true]);

        $this->get('/sections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sections/index')
                ->has('groups', 1)
                ->where('groups.0.name', 'Commerce')
                ->has('groups.0.types', 1)
                ->where('groups.0.types.0.slug', 'pricing-table')
                ->where('groups.0.types.0.count', 2));
    }

    // ──────────────────────────────────────────────
    // 2. show()
    // ──────────────────────────────────────────────
    public function test_a_type_page_lists_cards_that_link_into_their_page(): void
    {
        $pricing = $this->type();
        $page = $this->publishedPage();
        $section = $this->publishedSection($page, ['section_type_id' => $pricing->id, 'title' => 'Plans']);
        $this->examples($pricing, 2);

        $this->get('/sections/pricing-table')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('sections/show')
                ->where('device', 'desktop')
                ->where('sections.total', 3)
                ->where('seo.title', 'Pricing table examples from real websites')
                ->where('seo.noindex', false)
                ->where('seo.canonical', route('sections.show', ['sectionType' => 'pricing-table']))
                ->has('sections.items.2', fn (Assert $card) => $card
                    ->where('id', $section->id)
                    ->where('title', 'Plans')
                    ->where('href', route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]).'#'.$section->slug)
                    ->where('copy.uigarage', 'section')
                    ->where('copy_image', "/downloads/sections/{$section->id}/desktop/clean")
                    ->etc()));
    }

    public function test_an_empty_type_is_a_404_and_a_thin_one_is_noindex(): void
    {
        $this->type('Empty', 'empty');
        $this->get('/sections/empty')->assertNotFound();

        $thin = $this->type('Thin', 'thin');
        $this->examples($thin, 1);
        $this->get('/sections/thin')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', true));
    }

    public function test_the_mobile_view_shows_mobile_crops_only_and_is_noindex(): void
    {
        $pricing = $this->type();
        $this->examples($pricing, 3);
        $phone = $this->publishedSection($this->publishedPage(), [
            'section_type_id' => $pricing->id,
            'boxes' => ['mobile' => ['x' => 0, 'y' => 0, 'width' => 390, 'height' => 700]],
        ]);

        $this->get('/sections/pricing-table?device=mobile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('device', 'mobile')
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $phone->id)
                ->where('seo.noindex', true));
    }

    public function test_sections_on_pages_that_are_not_public_are_left_out(): void
    {
        $pricing = $this->type();
        $draft = Page::factory()->create();
        $this->publishedSection($draft, ['section_type_id' => $pricing->id]);

        $this->get('/sections/pricing-table')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Sitemap
    // ──────────────────────────────────────────────
    public function test_the_sitemap_lists_sections_and_types_with_three_examples(): void
    {
        $this->examples($this->type(), 3);
        $this->examples($this->type('Thin', 'thin'), 1);

        $xml = (string) $this->get('/sitemap.xml')->getContent();

        $this->assertStringContainsString('<loc>'.route('sections.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('sections.show', ['sectionType' => 'pricing-table']).'</loc>', $xml);
        $this->assertStringNotContainsString(route('sections.show', ['sectionType' => 'thin']), $xml);
    }
}
