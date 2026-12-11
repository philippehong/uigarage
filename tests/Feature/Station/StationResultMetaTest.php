<?php

/**
 * StationResultMetaTest
 *
 * Head tags in the page result (spec 006, US6): stored, trimmed, the OG
 * image queued for copying, and a page type guessed from the title when
 * the address gave none.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Storage     - meta saved, OG image job queued once
 * 2. Trimming    - long text cut, a bad image address dropped
 * 3. Older build - no meta sent keeps what the page had
 * 4. Page type   - title rules when the station sent none
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Station;

use App\Jobs\FetchOgImageJob;
use App\Models\PageType;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class StationResultMetaTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
        Queue::fake();
    }

    /** @return array<string, mixed> */
    private function resultWithMeta(array $meta): array
    {
        return [...$this->validResult(), 'meta' => $meta];
    }

    // ──────────────────────────────────────────────
    // 1. Storage
    // ──────────────────────────────────────────────
    public function test_meta_is_stored_and_the_og_image_is_queued(): void
    {
        // Arrange
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $this->resultWithMeta([
            'description' => 'Plans for teams of every size.',
            'og_title' => 'Linear pricing',
            'og_description' => 'Free to start.',
            'og_image' => 'https://linear.app/og/pricing.png',
            'h1' => 'Pricing',
        ]), $headers)->assertOk();

        // Assert
        $page->refresh();
        $this->assertSame('Plans for teams of every size.', $page->meta_description);
        $this->assertSame('Linear pricing', $page->og_title);
        $this->assertSame('Free to start.', $page->og_description);
        $this->assertSame('https://linear.app/og/pricing.png', $page->og_image_url);
        $this->assertNotNull($page->meta_checked_at);
        Queue::assertPushed(FetchOgImageJob::class, fn (FetchOgImageJob $job) => $job->pageId === $page->id);
    }

    public function test_an_og_image_already_copied_is_not_queued_again(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $url = 'https://linear.app/og/pricing.png';
        $page->forceFill(['og_image' => ['path' => 'x.avif', 'width' => 1200, 'height' => 630, 'source_url' => $url]])->save();

        $this->postJson("/api/station/pages/{$page->id}/result", $this->resultWithMeta(['og_image' => $url]), $headers)->assertOk();

        Queue::assertNotPushed(FetchOgImageJob::class);
    }

    // ──────────────────────────────────────────────
    // 2. Trimming
    // ──────────────────────────────────────────────
    public function test_long_text_is_cut_and_a_bad_image_address_is_dropped(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/pages/{$page->id}/result", $this->resultWithMeta([
            'description' => str_repeat('a', 900),
            'og_image' => 'data:image/png;base64,AAAA',
        ]), $headers)->assertOk();

        $page->refresh();
        $this->assertSame(500, mb_strlen((string) $page->meta_description));
        $this->assertNull($page->og_image_url);
        Queue::assertNotPushed(FetchOgImageJob::class);
    }

    // ──────────────────────────────────────────────
    // 3. Older build
    // ──────────────────────────────────────────────
    public function test_a_result_without_meta_keeps_what_the_page_had(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $page->forceFill(['meta_description' => 'Kept.'])->save();

        $this->postJson("/api/station/pages/{$page->id}/result", $this->validResult(), $headers)->assertOk();

        $this->assertSame('Kept.', $page->refresh()->meta_description);
    }

    // ──────────────────────────────────────────────
    // 4. Page type
    // ──────────────────────────────────────────────
    public function test_a_page_type_is_guessed_from_the_title_when_none_was_sent(): void
    {
        // Arrange - an address no rule knows, a title that says it all
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();
        $page->forceFill(['path' => '/join-us', 'url' => 'https://linear.app/join-us'])->save();
        $body = [...$this->resultWithMeta(['h1' => 'Build with us']), 'page_type' => null, 'title' => 'Careers | Linear'];

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $body, $headers)->assertOk();

        // Assert
        $this->assertSame(PageType::where('slug', 'careers')->value('id'), $page->refresh()->page_type_id);
    }
}
