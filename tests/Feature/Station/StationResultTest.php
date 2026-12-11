<?php

/**
 * StationResultTest
 *
 * The page result: sections, tags, confidence, and the guarantees that a
 * bad post changes nothing and a repeated post never duplicates.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Happy path     - sections, slugs, tags, colours, page in review
 * 2. Confidence     - uncertain fields, landmark clash, pending keywords
 * 3. Validation     - unknown type, box outside, missing master: no change
 * 4. Idempotency    - a repeated post replaces
 * 5. State guards   - reviewed pages and unclaimed websites refuse
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Station;

use App\Enums\KeywordStatus;
use App\Enums\PageStatus;
use App\Models\Keyword;
use App\Models\Section;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class StationResultTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
    }

    // ──────────────────────────────────────────────
    // 1. Happy path
    // ──────────────────────────────────────────────
    public function test_a_valid_result_creates_sections_and_puts_the_page_in_review(): void
    {
        // Arrange
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        // Act
        $response = $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers);

        // Assert
        $response->assertOk()->assertJsonPath('status', 'in_review')->assertJsonPath('sections', 3);

        $page->refresh();
        $this->assertSame(PageStatus::InReview, $page->status);
        $this->assertSame('pricing', $page->pageType?->slug);
        $this->assertSame('claude-cli', $page->tagger_driver);
        // Our own name, not the site's HTML title, which is kept aside
        $this->assertSame('Linear Pricing', $page->title);
        $this->assertSame('Pricing | Linear', $page->original_title);
        $this->assertNotNull($page->submitted_at);

        $sections = $page->sections()->get();
        $this->assertSame(['navbar', 'pricing-table', 'pricing-table-2'], $sections->pluck('slug')->all());

        $plans = $sections[1];
        $this->assertEqualsCanonicalizing(['minimal', 'bold'], $plans->styles->pluck('slug')->all());
        // Every keyword is approved at once since spec 007: none waits for an editor.
        $this->assertEqualsCanonicalizing(['monthly yearly toggle', 'glowing card border'], $plans->keywords->pluck('name')->all());
        $this->assertNull($plans->pending_keywords);
        $this->assertSame(KeywordStatus::Approved, Keyword::query()->where('name', 'glowing card border')->sole()->status);
        $this->assertSame(['headline' => 'Pricing'], $plans->structured_data['copy'] ?? null);

        $navbar = $sections[0];
        $roles = $navbar->colorBuckets->mapWithKeys(fn ($bucket) => [$bucket->pivot->role => $bucket->slug])->all();
        $this->assertSame(['background' => 'black', 'accent' => 'purple', 'tone' => 'dark'], $roles);
    }

    public function test_a_page_name_chosen_by_an_editor_survives_a_recapture(): void
    {
        // Arrange
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $page->forceFill(['title' => 'Linear Plans', 'original_title' => 'Pricing | Linear'])->save();

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)->assertOk();

        // Assert
        $this->assertSame('Linear Plans', $page->refresh()->title);
    }

    public function test_every_section_box_is_saved_full_width(): void
    {
        // Arrange - a box inside a centered container, like Stripe's
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $width = (int) $page->captures()->firstOrFail()->css_width;
        $body = $this->validResult();
        $body['sections'][1]['boxes']['desktop']['x'] = 120;
        $body['sections'][1]['boxes']['desktop']['width'] = $width - 240;

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertOk();

        // Assert - every section spans the page, top and height unchanged
        foreach ($page->sections()->get() as $index => $section) {
            $this->assertSame(0, $section->boxes['desktop']['x']);
            $this->assertSame($width, $section->boxes['desktop']['width']);
            $this->assertSame($body['sections'][$index]['boxes']['desktop']['y'], $section->boxes['desktop']['y']);
        }
    }

    // ──────────────────────────────────────────────
    // 2. Confidence
    // ──────────────────────────────────────────────
    public function test_low_confidence_fields_are_computed_and_counted(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)
            ->assertJsonPath('low_confidence', 2);

        $sections = $page->sections()->get();
        // Navbar in a <header>: agrees, nothing flagged.
        $this->assertSame([], $sections[0]->low_confidence_fields);
        // Station unsure of styles. New keywords no longer count: they are approved.
        $this->assertSame(['styles'], $sections[1]->low_confidence_fields);
        // A <footer> tagged as a pricing table.
        $this->assertSame(['section_type'], $sections[2]->low_confidence_fields);
        $this->assertSame(2, $page->fresh()?->low_confidence_count);
    }

    // ──────────────────────────────────────────────
    // 3. Validation
    // ──────────────────────────────────────────────
    public function test_an_unknown_section_type_is_refused_and_nothing_is_saved(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['sections'][1]['section_type'] = 'sparkle-zone';

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sections.section_type');

        $this->assertSame(0, Section::count());
        $this->assertSame(PageStatus::Capturing, $page->fresh()?->status);
    }

    public function test_a_box_outside_the_master_is_refused(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        // The master is 4,000 CSS px tall.
        $body['sections'][2]['boxes']['desktop']['y'] = 3900;

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sections.2.boxes.desktop');

        $this->assertSame(0, Section::count());
    }

    public function test_a_box_for_a_device_without_master_is_refused(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['sections'][0]['boxes']['mobile'] = ['x' => 0, 'y' => 0, 'width' => 390, 'height' => 60];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sections.0.boxes.mobile');
    }

    public function test_an_unknown_device_key_is_refused(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $body = $this->validResult();
        $body['sections'][0]['boxes'] = ['desktp' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]];

        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertUnprocessable();
    }

    // ──────────────────────────────────────────────
    // 4. Idempotency
    // ──────────────────────────────────────────────
    public function test_posting_the_same_result_twice_does_not_duplicate(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)->assertOk();
        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)->assertOk();

        $this->assertSame(3, Section::count());
    }

    // ──────────────────────────────────────────────
    // 5. State guards
    // ──────────────────────────────────────────────
    public function test_an_approved_page_refuses_a_late_result(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::Approved);

        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)->assertStatus(409);

        $this->assertSame(0, Section::count());
    }

    public function test_another_station_cannot_post_results(): void
    {
        // Arrange - the page belongs to the first station's claim
        $this->stationHeaders();
        $page = $this->claimedPage();
        $intruder = $this->stationHeaders();

        // Act + Assert
        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $intruder)->assertStatus(409);
    }
}
