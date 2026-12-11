<?php

/**
 * PageFontsTest
 *
 * Fonts per page (spec 006, US2 / FR-001 to FR-006): from the station,
 * from stored sections, and the backfill command.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Station fonts   - stored with role, weights, source; old payload still works
 * 2. Normalising     - "Inter" and "Inter var" become one row
 * 3. Source upgrades - unknown is replaced, a real source is kept
 * 4. Backfill        - fonts from stored layout trees, existing fonts kept
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Fonts;

use App\Models\Font;
use App\Models\Page;
use App\Models\Section;
use App\Services\Fonts\PageFonts;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class PageFontsTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
    }

    // ──────────────────────────────────────────────
    // 1. Station fonts
    // ──────────────────────────────────────────────
    public function test_the_station_fonts_are_stored_with_their_source(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['fonts'] = [
            ['family' => 'Inter', 'role' => 'body', 'weights' => [400, 500], 'uses' => 40, 'source' => 'google', 'file_host' => 'fonts.gstatic.com'],
            ['family' => 'Söhne', 'role' => 'heading', 'weights' => [600], 'uses' => 6, 'source' => 'self_hosted', 'file_host' => 'b.stripecdn.com'],
        ];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertOk();

        $fonts = $page->fonts()->get()->keyBy('slug');
        $this->assertSame('google', $fonts['inter']->source);
        $this->assertSame('https://fonts.google.com/specimen/Inter', $fonts['inter']->source_url);
        $this->assertSame('body', $fonts['inter']->pivot->role);
        $this->assertSame([400, 500], json_decode($fonts['inter']->pivot->weights, true));
        $this->assertSame('self_hosted', $fonts['sohne']->source);
        $this->assertSame('heading', $fonts['sohne']->pivot->role);
    }

    public function test_a_result_without_fonts_uses_the_section_trees(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['sections'][0]['structured_data'] = ['layout' => ['tree' => $this->tree()]];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertOk();

        $this->assertEqualsCanonicalizing(['inter', 'jetbrains-mono'], $page->fonts()->pluck('slug')->unique()->values()->all());
        $this->assertSame('unknown', Font::where('slug', 'inter')->value('source'));
    }

    public function test_bad_fonts_are_refused(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['fonts'] = [['family' => 'Inter', 'role' => 'banner']];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fonts.0.role');
    }

    // ──────────────────────────────────────────────
    // 2. Normalising
    // ──────────────────────────────────────────────
    public function test_spellings_of_one_font_are_one_row(): void
    {
        $page = Page::factory()->create();

        app(PageFonts::class)->save($page, [
            ['family' => 'Inter', 'role' => 'body', 'weights' => [400], 'uses' => 3],
            ['family' => 'Inter var', 'role' => 'body', 'weights' => [600], 'uses' => 2],
            ['family' => 'Font Awesome 6 Free', 'role' => 'body', 'uses' => 9],
        ]);

        $fonts = $page->fonts()->get();
        $this->assertCount(1, $fonts);
        $this->assertSame(5, $fonts[0]->pivot->uses);
        $this->assertSame([400, 600], json_decode($fonts[0]->pivot->weights, true));
    }

    // ──────────────────────────────────────────────
    // 3. Source upgrades
    // ──────────────────────────────────────────────
    public function test_a_known_source_replaces_unknown_but_is_never_undone(): void
    {
        Font::findOrMake('Inter');
        $this->assertSame('unknown', Font::where('slug', 'inter')->value('source'));

        Font::findOrMake('Inter', 'google');
        $this->assertSame('google', Font::where('slug', 'inter')->value('source'));

        Font::findOrMake('Inter');
        $this->assertSame('google', Font::where('slug', 'inter')->value('source'));
        $this->assertSame('system', Font::findOrMake('Arial', 'google')->source);
    }

    // ──────────────────────────────────────────────
    // 4. Backfill
    // ──────────────────────────────────────────────
    public function test_backfill_fills_pages_without_fonts_only(): void
    {
        $old = Page::factory()->create();
        Section::factory()->for($old)->create(['structured_data' => ['layout' => ['tree' => $this->tree()]]]);
        $described = Page::factory()->create();
        app(PageFonts::class)->save($described, [['family' => 'Graphik', 'role' => 'body', 'source' => 'self_hosted']]);

        $this->artisan('fonts:backfill')->assertSuccessful();

        $roles = $old->fonts()->get()->mapWithKeys(fn (Font $font) => [$font->slug.'|'.$font->pivot->role => $font->pivot->uses])->all();
        $this->assertSame(['inter|heading' => 1, 'inter|body' => 1, 'inter|button' => 1, 'jetbrains-mono|code' => 1], $roles);
        $this->assertSame(['graphik'], $described->fonts()->pluck('slug')->all());
    }

    /** @return array<string, mixed> */
    private function tree(): array
    {
        return [
            'type' => 'section',
            'children' => [
                ['type' => 'heading', 'level' => 1, 'text' => 'Ship faster', 'style' => ['font' => 'Inter', 'size' => 56, 'weight' => 700]],
                ['type' => 'text', 'text' => 'A long paragraph', 'style' => ['font' => 'Inter', 'size' => 18, 'weight' => 400]],
                ['type' => 'button', 'text' => 'Start', 'style' => ['font' => 'Inter', 'size' => 15, 'weight' => 500]],
                ['type' => 'text', 'text' => 'npm i', 'style' => ['font' => 'JetBrains Mono', 'size' => 14, 'weight' => 400]],
            ],
        ];
    }
}
