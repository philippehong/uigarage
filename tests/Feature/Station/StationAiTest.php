<?php

/**
 * StationAiTest
 *
 * The AI steps run by the station after a website: the server hands out
 * the questions and applies the answers (StationAiController).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture   - a website this station captured, one page in review
 * 2. Tasks     - auto-fill and type check questions, checked pages skipped
 * 3. Answers   - applied with the usual guards, page marked checked
 * 4. Guards    - another station, server with its own AI, a new capture
 * 5. Fonts     - font category question only for stations that know it (spec 012)
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Station;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Capture;
use App\Models\Font;
use App\Models\Industry;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Station;
use App\Models\Website;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class StationAiTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    /** @var array<string, string> */
    private array $headers;

    private Website $website;

    private Page $page;

    private Section $quotes;

    private Section $hero;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
        // The server in Docker has no Claude Code.
        config(['uigarage.autofill.driver' => 'none']);
        $this->headers = $this->stationHeaders();

        // Finished by this station: back in review, claim kept.
        $this->website = Website::factory()->create(['industry_id' => null, 'secondary_industry_id' => null]);
        $this->website->forceFill(['status' => WebsiteStatus::InReview, 'claimed_by_station_id' => $this->station->id])->save();

        $this->page = Page::factory()->for($this->website)->inReview()->create();
        Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 6000, 'density' => 2]);
        $type = fn (string $slug) => SectionType::where('slug', $slug)->value('id');
        $this->hero = Section::factory()->for($this->page)->create([
            'position' => 0, 'slug' => 'hero', 'section_type_id' => $type('hero'),
            'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 800]],
        ]);
        $this->quotes = Section::factory()->for($this->page)->create([
            'position' => 1, 'slug' => 'features-grid', 'section_type_id' => $type('features-grid'),
            'boxes' => ['desktop' => ['x' => 0, 'y' => 800, 'width' => 1440, 'height' => 900]],
            'structured_data' => ['copy' => ['headings' => ['What our customers say']]],
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. Tasks
    // ──────────────────────────────────────────────
    public function test_it_lists_the_autofill_question_and_one_type_check_per_unchecked_page(): void
    {
        // Arrange - a second page was checked already
        $checked = Page::factory()->for($this->website)->inReview()->create(['type_checked_at' => now()]);
        Section::factory()->for($checked)->create(['position' => 0]);

        // Act
        $response = $this->postJson("/api/station/websites/{$this->website->id}/ai-tasks", [], $this->headers);

        // Assert
        $response->assertOk();
        $tasks = collect($response->json('tasks'));
        $this->assertSame(['autofill', 'type_check'], $tasks->pluck('kind')->all());
        $this->assertSame([$this->website->id, $this->page->id], $tasks->pluck('id')->all());
        $this->assertStringContainsString('What our customers say', (string) $tasks[1]['user']);
        $this->assertSame(['sections'], $tasks[1]['schema']['required']);
        $this->assertStringContainsString('allowed_industries', (string) $tasks[0]['user']);
    }

    // ──────────────────────────────────────────────
    // 3. Answers
    // ──────────────────────────────────────────────
    public function test_a_type_check_answer_changes_sure_types_only_and_marks_the_page_checked(): void
    {
        // Arrange - the editor retyped the hero while the AI was thinking
        $this->hero->update(['type_source' => Section::TYPE_FROM_EDITOR]);

        // Act
        $this->postJson("/api/station/pages/{$this->page->id}/type-check-answer", [
            'driver' => 'claude-cli',
            'answer' => ['sections' => [
                ['id' => $this->quotes->id, 'type' => 'testimonials', 'sure' => true],
                ['id' => $this->hero->id, 'type' => 'navbar', 'sure' => true],
            ]],
        ], $this->headers)->assertOk()->assertJson(['changed' => 1]);

        // Assert
        $this->assertSame('testimonials', $this->quotes->refresh()->sectionType->slug);
        $this->assertSame(Section::TYPE_FROM_AI, $this->quotes->type_source);
        $this->assertSame('hero', $this->hero->refresh()->sectionType->slug);
        $this->assertNotNull($this->page->refresh()->type_checked_at);
        $this->postJson("/api/station/websites/{$this->website->id}/ai-tasks", [], $this->headers)
            ->assertJsonMissing(['kind' => 'type_check']);
    }

    public function test_an_autofill_answer_fills_only_empty_fields_and_records_the_driver(): void
    {
        $industry = Industry::query()->whereNotNull('parent_id')->firstOrFail();

        $this->postJson("/api/station/websites/{$this->website->id}/autofill-answer", [
            'driver' => 'claude-cli',
            'answer' => ['industry' => $industry->slug, 'second_industry' => 'not-a-real-slug', 'styles' => [], 'page_types' => []],
        ], $this->headers)->assertOk()->assertJson(['filled' => ['industry']]);

        $this->website->refresh();
        $this->assertSame($industry->id, $this->website->industry_id);
        $this->assertNull($this->website->secondary_industry_id);
        $this->assertSame('claude-cli', $this->website->autofill['driver']);
    }

    public function test_an_answer_needs_a_known_driver(): void
    {
        $this->postJson("/api/station/pages/{$this->page->id}/type-check-answer", ['driver' => 'shell', 'answer' => ['sections' => []]], $this->headers)
            ->assertUnprocessable();
    }

    // ──────────────────────────────────────────────
    // 4. Guards
    // ──────────────────────────────────────────────
    public function test_another_station_gets_a_409(): void
    {
        [, $token] = Station::issueToken('Other Mac');

        $this->postJson("/api/station/websites/{$this->website->id}/ai-tasks", [], ['Authorization' => "Bearer {$token}"])
            ->assertStatus(409);
    }

    public function test_a_server_with_its_own_ai_hands_out_nothing(): void
    {
        config(['uigarage.autofill.driver' => 'claude-cli']);

        $this->postJson("/api/station/websites/{$this->website->id}/ai-tasks", [], $this->headers)
            ->assertOk()->assertExactJson(['tasks' => []]);
    }

    public function test_a_new_capture_makes_the_page_due_for_a_check_again(): void
    {
        // Arrange - checked, then retaken by the station
        $page = $this->claimedPage();
        $page->forceFill(['type_checked_at' => now()])->save();

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $this->headers)->assertOk();

        // Assert
        $this->assertNull($page->refresh()->type_checked_at);
        $this->assertSame(PageStatus::InReview, $page->status);
    }

    // ──────────────────────────────────────────────
    // 5. Fonts
    // ──────────────────────────────────────────────
    public function test_font_categories_are_asked_only_of_a_station_that_knows_the_task(): void
    {
        // Arrange - a paid font the rules could only guess from its CSS
        $sohne = Font::findOrMake('Söhne', 'self_hosted');
        $sohne->update(['category' => 'sans-serif', 'category_source' => 'css']);
        $this->page->fonts()->attach($sohne->id, ['role' => 'heading', 'weights' => '[]', 'uses' => 3]);
        $url = "/api/station/websites/{$this->website->id}/ai-tasks";

        // Act + Assert - an older station (no kinds) never gets it
        $old = collect($this->postJson($url, [], $this->headers)->json('tasks'))->pluck('kind')->all();
        $this->assertNotContains('font_categories', $old);

        $tasks = collect($this->postJson($url, ['kinds' => ['autofill', 'type_check', 'font_categories']], $this->headers)->json('tasks'));
        $font = $tasks->firstWhere('kind', 'font_categories');
        $this->assertNotNull($font);
        $this->assertStringContainsString('sohne', (string) $font['user']);
    }

    public function test_a_font_categories_answer_fills_weak_fonts_only(): void
    {
        // Arrange - Söhne has a CSS guess, Inter is settled by Google tags
        $sohne = Font::findOrMake('Söhne', 'self_hosted');
        $sohne->update(['category' => 'serif', 'category_source' => 'css']);
        $inter = Font::findOrMake('Inter', 'google');
        $inter->update(['category' => 'sans-serif', 'subcategory' => 'Neo grotesque', 'category_source' => 'google']);

        // Act
        $this->postJson("/api/station/websites/{$this->website->id}/font-categories-answer", [
            'driver' => 'claude-cli',
            'answer' => ['fonts' => [
                ['slug' => 'sohne', 'category' => 'sans-serif', 'subcategory' => 'Grotesque'],
                ['slug' => 'inter', 'category' => 'display', 'subcategory' => null],
                ['slug' => 'sohne', 'category' => 'made-up', 'subcategory' => null],
            ]],
        ], $this->headers)->assertOk()->assertJson(['changed' => 1]);

        // Assert
        $this->assertSame(['sans-serif', 'Grotesque', 'ai'], [$sohne->refresh()->category, $sohne->subcategory, $sohne->category_source]);
        $this->assertSame('sans-serif', $inter->refresh()->category);
    }
}
