<?php

/**
 * FontCategoriesTest
 *
 * Spec 012, US2-US4: every font gets a category from the cheapest source
 * that knows it, a weaker source never overwrites a stronger one, an
 * editor's choice always wins, and /fonts lets people browse by category.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Google tags  - the CSV rules (monospace wins, display themes, names)
 * 2. Rules        - Google, then the name, then the CSS fallback
 * 3. Trust order  - CSS never replaces Google; editor is never replaced
 * 4. Capture      - the station's fallback reaches the font
 * 5. AI           - only weak fonts are asked about
 * 6. Command      - fonts:categorize fills stored fonts
 * 7. Public pages - /fonts, /fonts/category/{category}, similar fonts
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\FontCategorizer
 * @see App\Services\Fonts\GoogleFontTags
 */

namespace Tests\Feature\Fonts;

use App\Models\Font;
use App\Models\Page;
use App\Services\Fonts\FontCategorizer;
use App\Services\Fonts\GoogleFontTags;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class FontCategoriesTest extends TestCase
{
    use CreatesPublicPages;
    use InteractsWithStation;
    use RefreshDatabase;

    private function categorizer(): FontCategorizer
    {
        return app(FontCategorizer::class);
    }

    /** @return array{0: string|null, 1: string|null, 2: string|null} */
    private function answerOf(Font $font): array
    {
        $font->refresh();

        return [$font->category, $font->subcategory, $font->category_source];
    }

    // ──────────────────────────────────────────────
    // 1. Google tags
    // ──────────────────────────────────────────────
    public function test_google_tags_become_one_category_per_family(): void
    {
        $csv = implode("\n", [
            'Family,Axes,Group/Tag,Weight',
            'JetBrains Mono,,/Monospace/Monospace,100',
            'JetBrains Mono,,/Sans/Geometric,70',
            'Inter,,/Sans/Neo Grotesque,100',
            'Inter,,/Sans/Geometric,20',
            'Inter,,/Quality/Drawing,70',
            'Lobster,,/Script/Informal,40',
            'Press Start 2P,,/Theme/Pixel,100',
            'Press Start 2P,,/Sans/Geometric,30',
            'Space Grotesk,,/Sans/Neo Grotesque,100',
            'Space Grotesk,,/Theme/Techno,100',
            'Only Quality,,/Quality/Drawing,80',
            'Recursive,"wght@400",/Sans/Humanist,90',
        ]);

        $answers = GoogleFontTags::parseCsv($csv);

        $this->assertSame(['monospace', null], $answers['JetBrains Mono']);
        $this->assertSame(['sans-serif', 'Neo grotesque'], $answers['Inter']);
        $this->assertSame(['script', 'Casual'], $answers['Lobster']);
        $this->assertSame(['display', 'Pixel'], $answers['Press Start 2P']);
        // Techno is a mood, not a display shape
        $this->assertSame(['sans-serif', 'Neo grotesque'], $answers['Space Grotesk']);
        $this->assertArrayNotHasKey('Only Quality', $answers);
        // Rows for one axis value describe a single instance, not the family
        $this->assertArrayNotHasKey('Recursive', $answers);
    }

    public function test_the_committed_google_file_knows_common_fonts(): void
    {
        $tags = new GoogleFontTags;

        $this->assertSame(['sans-serif', 'Neo grotesque'], $tags->lookup('Inter'));
        $this->assertSame(['serif', 'Didone'], $tags->lookup('playfair display'));
        $this->assertSame('script', $tags->lookup('Caveat')[0] ?? null);
        $this->assertNull($tags->lookup('Söhne'));
    }

    // ──────────────────────────────────────────────
    // 2. Rules
    // ──────────────────────────────────────────────
    public function test_each_rule_fills_a_font_it_knows(): void
    {
        $inter = Font::findOrMake('Inter', 'google');
        $mono = Font::findOrMake('GT America Mono', 'self_hosted');
        $sohne = Font::findOrMake('Söhne', 'self_hosted');
        $mystery = Font::findOrMake('Mystery Display', 'self_hosted');

        $this->categorizer()->categorize($inter);
        $this->categorizer()->categorize($mono);
        $this->categorizer()->categorize($sohne, 'sans-serif');
        $this->categorizer()->categorize($mystery);

        $this->assertSame(['sans-serif', 'Neo grotesque', 'google'], $this->answerOf($inter));
        $this->assertSame(['monospace', null, 'name'], $this->answerOf($mono));
        $this->assertSame(['sans-serif', null, 'css'], $this->answerOf($sohne));
        $this->assertSame([null, null, null], $this->answerOf($mystery));
    }

    // ──────────────────────────────────────────────
    // 3. Trust order
    // ──────────────────────────────────────────────
    public function test_a_weaker_source_never_replaces_a_stronger_one(): void
    {
        // A CSS fallback of "serif" does not undo Google's "sans-serif"
        $inter = Font::findOrMake('Inter', 'google');
        $this->categorizer()->categorize($inter);
        $this->categorizer()->categorize($inter, 'serif');
        $this->assertSame('google', $this->answerOf($inter)[2]);

        // An editor's Display survives every later rule and AI answer
        $this->categorizer()->setByEditor($inter, 'display', 'Wide');
        $this->categorizer()->categorize($inter, 'sans-serif');
        $this->categorizer()->applyAiAnswer(['fonts' => [['slug' => 'inter', 'category' => 'serif', 'subcategory' => null]]]);
        $this->assertSame(['display', 'Wide', 'editor'], $this->answerOf($inter));

        // Clearing it hands the font back to the rules
        $this->categorizer()->setByEditor($inter, null, null);
        $this->assertSame('google', $this->answerOf($inter)[2]);
    }

    // ──────────────────────────────────────────────
    // 4. Capture
    // ──────────────────────────────────────────────
    public function test_the_station_fallback_categorises_a_paid_font(): void
    {
        $this->seed(TaxonomySeeder::class);
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['fonts'] = [
            ['family' => 'Tiempos Headline', 'role' => 'heading', 'source' => 'self_hosted', 'fallback' => 'serif'],
            ['family' => 'Inter', 'role' => 'body', 'source' => 'google', 'fallback' => 'sans-serif'],
        ];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertOk();

        $fonts = $page->fonts()->get()->keyBy('slug');
        $this->assertSame(['serif', 'css'], [$fonts['tiempos-headline']->category, $fonts['tiempos-headline']->category_source]);
        $this->assertSame('google', $fonts['inter']->category_source);
    }

    // ──────────────────────────────────────────────
    // 5. AI
    // ──────────────────────────────────────────────
    public function test_only_fonts_without_a_strong_answer_go_to_the_ai(): void
    {
        $inter = Font::findOrMake('Inter', 'google');
        $this->categorizer()->categorize($inter);
        $sohne = Font::findOrMake('Söhne', 'self_hosted');
        $this->categorizer()->categorize($sohne, 'sans-serif');
        $mystery = Font::findOrMake('Mystery', 'self_hosted');
        $arial = Font::findOrMake('Arial');

        $asked = $this->categorizer()->needsAi(Font::all())->pluck('slug')->sort()->values()->all();
        $this->assertSame(['mystery', 'sohne'], $asked);
        $this->assertNotNull($this->categorizer()->aiRequest(Font::all()));
        $this->assertTrue($arial->is_system);
    }

    // ──────────────────────────────────────────────
    // 6. Command
    // ──────────────────────────────────────────────
    public function test_the_command_fills_stored_fonts_from_the_rules(): void
    {
        Font::findOrMake('Inter', 'google');
        Font::findOrMake('Roboto Slab', 'google');

        $this->artisan('fonts:categorize')->assertSuccessful();

        $this->assertSame('sans-serif', Font::where('slug', 'inter')->value('category'));
        $this->assertSame('slab-serif', Font::where('slug', 'roboto-slab')->value('category'));
    }

    // ──────────────────────────────────────────────
    // 7. Public pages
    // ──────────────────────────────────────────────
    private function fontOnNewSite(string $name): Font
    {
        $font = Font::findOrMake($name, 'google');
        $this->categorizer()->categorize($font);
        $page = $this->publishedPage();
        $page->fonts()->attach($font, ['role' => 'body', 'weights' => '[400]', 'uses' => 5]);

        return $font;
    }

    public function test_fonts_hub_lists_categories_and_their_fonts(): void
    {
        $this->fontOnNewSite('Inter');
        $this->fontOnNewSite('Lora');
        $hidden = Font::findOrMake('Review Only', 'google');
        Page::factory()->inReview()->create()->fonts()->attach($hidden, ['role' => 'body', 'weights' => '[]', 'uses' => 1]);

        $this->get('/fonts')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('fonts/index')
            ->where('total', 2)
            ->where('categories.0.slug', 'sans-serif')
            ->where('categories.1.slug', 'serif')
            ->where('groups.0.label', 'Sans serif')
            ->where('groups.0.fonts.0.name', 'Inter')
            ->where('groups.1.fonts.0.name', 'Lora'));
    }

    public function test_a_category_page_groups_by_subcategory_and_404s_when_empty(): void
    {
        $this->fontOnNewSite('Lora');
        $this->fontOnNewSite('Playfair Display');

        $this->get('/fonts/category/serif')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('activeCategory', 'serif')
            ->where('seo.title', 'Serif fonts used on real websites')
            ->has('groups', 2));
        $this->get('/fonts/category/monospace')->assertNotFound();
        $this->get('/fonts/category/not-a-category')->assertNotFound();
    }

    public function test_a_font_page_shows_its_category_and_similar_fonts(): void
    {
        $inter = $this->fontOnNewSite('Inter');
        $this->fontOnNewSite('Manrope');
        $this->fontOnNewSite('Lora');

        $this->get("/fonts/{$inter->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('font.category.label', 'Sans serif')
            ->where('font.category.subcategory', 'Neo grotesque')
            ->has('similar', 1)
            ->where('similar.0.name', 'Manrope'));
    }
}
