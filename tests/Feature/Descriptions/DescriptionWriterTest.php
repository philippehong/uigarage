<?php

/**
 * DescriptionWriterTest
 *
 * The AI descriptions: what is sent, what is saved, what is refused, the
 * artisan command and the job queued when the station finishes.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Writer   - fills empty fields, keeps editor text, checks the reply
 * 2. Command  - needs a key, skips a failed website
 * 3. Finish   - queues the job only when a key is set
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Descriptions;

use App\Enums\PageStatus;
use App\Jobs\WriteDescriptionsJob;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Website;
use App\Services\Descriptions\DescriptionModel;
use App\Services\Descriptions\DescriptionWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithStation;
use Tests\Fakes\FakeDescriptionModel;
use Tests\TestCase;

class DescriptionWriterTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    private function fake(FakeDescriptionModel $model): FakeDescriptionModel
    {
        $this->app->instance(DescriptionModel::class, $model);

        return $model;
    }

    /** @return array{0: Website, 1: Page} */
    private function stripe(): array
    {
        $website = Website::factory()->create([
            'name' => 'Stripe', 'domain' => 'stripe.com',
            'industry_id' => Industry::factory()->create(['name' => 'Payments'])->id,
        ]);
        $page = Page::factory()->for($website)->status(PageStatus::InReview)->create([
            'path' => '/pricing', 'title' => null, 'original_title' => 'Pricing & Fees | Stripe', 'description' => null,
            'page_type_id' => PageType::factory()->create(['name' => 'Pricing'])->id,
        ]);
        Section::factory()->for($page)->create(['section_type_id' => SectionType::factory()->create(['name' => 'Hero'])->id]);
        Section::factory()->for($page)->create(['is_hidden' => true, 'section_type_id' => SectionType::factory()->create(['name' => 'Footer'])->id]);

        return [$website, $page];
    }

    // ──────────────────────────────────────────────
    // 1. Writer
    // ──────────────────────────────────────────────
    public function test_it_sends_the_facts_and_saves_both_descriptions(): void
    {
        // Arrange
        [$website, $page] = $this->stripe();
        $model = $this->fake(new FakeDescriptionModel([
            'website' => 'Stripe builds payment tools for online businesses. UI Garage has its pricing page.',
            'pages' => [['id' => $page->id, 'description' => "  Stripe's pricing page lists its fees.\n It opens with a hero. "]],
        ]));

        // Act
        $saved = app(DescriptionWriter::class)->write($website);

        // Assert - facts carry the site title and only visible sections
        $facts = $model->requests[0];
        $this->assertSame('Payments', $facts['website']['industry']);
        $this->assertSame('Pricing & Fees | Stripe', $facts['pages'][0]['site_title']);
        $this->assertSame('stripe.com/pricing', $facts['pages'][0]['address']);
        $this->assertSame(['Hero'], $facts['pages'][0]['sections']);
        $this->assertSame(['website' => true, 'pages' => 1], $saved);
        $this->assertSame('Stripe builds payment tools for online businesses. UI Garage has its pricing page.', $website->fresh()?->description);
        $this->assertSame("Stripe's pricing page lists its fees. It opens with a hero.", $page->fresh()?->description);
    }

    public function test_editor_text_is_kept_and_a_done_website_costs_no_request(): void
    {
        // Arrange - everything already written
        [$website, $page] = $this->stripe();
        $website->forceFill(['description' => 'Written by an editor.'])->save();
        $page->forceFill(['description' => 'Also by an editor.'])->save();
        $model = $this->fake(new FakeDescriptionModel(['website' => 'AI text', 'pages' => []]));

        // Act
        $saved = app(DescriptionWriter::class)->write($website);

        // Assert
        $this->assertSame([], $model->requests);
        $this->assertSame(['website' => false, 'pages' => 0], $saved);
        $this->assertSame('Written by an editor.', $website->fresh()?->description);
    }

    public function test_bad_replies_are_not_saved(): void
    {
        // Arrange - empty website text, a page we did not ask about, a too long page text
        [$website, $page] = $this->stripe();
        $other = Page::factory()->status(PageStatus::InReview)->create();
        $this->fake(new FakeDescriptionModel([
            'website' => '   ',
            'pages' => [
                ['id' => $other->id, 'description' => 'Not this website.'],
                ['id' => $page->id, 'description' => str_repeat('word ', 100)],
            ],
        ]));

        // Act
        $saved = app(DescriptionWriter::class)->write($website);

        // Assert
        $this->assertSame(['website' => false, 'pages' => 0], $saved);
        $this->assertNull($website->fresh()?->description);
        $this->assertNull($other->fresh()?->description);
        $this->assertNull($page->fresh()?->description);
    }

    // ──────────────────────────────────────────────
    // 2. Command
    // ──────────────────────────────────────────────
    public function test_the_command_needs_a_key(): void
    {
        $this->fake(new FakeDescriptionModel(configured: false));

        $this->artisan('descriptions:write')
            ->expectsOutputToContain('Set ANTHROPIC_API_KEY')
            ->assertFailed();
    }

    public function test_the_command_reports_a_failed_website_and_carries_on(): void
    {
        // Arrange
        [$website] = $this->stripe();
        $this->fake(new FakeDescriptionModel(fails: true));

        // Act + Assert - the error is shown, the description stays empty
        $this->artisan('descriptions:write', ['website' => $website->slug])
            ->expectsOutputToContain('Stripe: skipped')
            ->assertSuccessful();
        $this->assertNull($website->fresh()?->description);
    }

    // ──────────────────────────────────────────────
    // 3. Finish
    // ──────────────────────────────────────────────
    public function test_finishing_a_website_queues_the_descriptions(): void
    {
        // Arrange
        Queue::fake();
        $this->fake(new FakeDescriptionModel);
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::InReview);

        // Act
        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        // Assert
        Queue::assertPushed(WriteDescriptionsJob::class, fn (WriteDescriptionsJob $job) => $job->websiteId === $page->website_id);
    }

    public function test_without_a_key_finishing_queues_no_descriptions(): void
    {
        Queue::fake();
        $this->fake(new FakeDescriptionModel(configured: false));
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::InReview);

        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        Queue::assertNotPushed(WriteDescriptionsJob::class);
    }
}
