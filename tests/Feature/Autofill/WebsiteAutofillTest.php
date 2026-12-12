<?php

/**
 * WebsiteAutofillTest
 *
 * Auto-fill of the review fields (spec 006), with the AI command line
 * tool faked through Process.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Rules     - description from the home page, page types from addresses
 * 2. AI        - industries, styles, leftover page types; bad slugs dropped
 * 3. Safety    - editor values kept, --force refills only our own, AI off,
 *                AI failure keeps the rule results
 * 4. Drivers   - claude-cli and codex-cli command lines
 * 5. Wiring    - finish queues the job, the command, the review hint
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Autofill;

use App\Enums\PageStatus;
use App\Jobs\AutofillWebsiteJob;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Style;
use App\Models\Website;
use App\Services\Autofill\WebsiteAutofill;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class WebsiteAutofillTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
    }

    // A website with a home page (with meta) and an untyped "/method" page.
    /** @return array{0: Website, 1: Page, 2: Page} */
    private function website(): array
    {
        $website = Website::factory()->create(['name' => 'Linear', 'domain' => 'linear.app', 'description' => null, 'industry_id' => null, 'secondary_industry_id' => null]);
        $home = Page::factory()->for($website)->status(PageStatus::InReview)->create([
            'path' => '/homepage', 'url' => 'https://linear.app/homepage', 'page_type_id' => null,
            'meta_description' => 'Linear is a purpose-built tool for planning and building products.',
        ]);
        $method = Page::factory()->for($website)->status(PageStatus::InReview)->create([
            'path' => '/method', 'url' => 'https://linear.app/method', 'page_type_id' => null, 'original_title' => 'The Linear Method',
        ]);

        return [$website, $home, $method];
    }

    // The fake Claude Code answer, in its --output-format json envelope.
    private function fakeClaude(array $answer): void
    {
        config(['uigarage.autofill.driver' => 'claude-cli']);
        Process::fake(['*' => Process::result(json_encode(['type' => 'result', 'is_error' => false, 'structured_output' => $answer]))]);
    }

    private function aiAnswer(Page $method): array
    {
        return [
            'industry' => 'project-management',
            'second_industry' => 'developer-tools',
            'styles' => ['minimal', 'neo-brutalism', 'made-up-style'],
            'page_types' => [['page_id' => $method->id, 'page_type' => 'about']],
        ];
    }

    // ──────────────────────────────────────────────
    // 1. Rules
    // ──────────────────────────────────────────────
    public function test_rules_fill_the_description_and_page_types_without_ai(): void
    {
        [$website, $home] = $this->website();

        $filled = app(WebsiteAutofill::class)->run($website);

        $this->assertSame('Linear is a purpose-built tool for planning and building products.', $website->fresh()?->description);
        $this->assertSame(PageType::where('slug', 'home')->value('id'), $home->fresh()?->page_type_id);
        $this->assertSame(['description', "page_type:{$home->id}"], $filled);
        $this->assertSame('rules', $website->fresh()?->autofill['driver']);
        $this->assertNotNull($website->fresh()?->autofilled_at);
    }

    // ──────────────────────────────────────────────
    // 2. AI
    // ──────────────────────────────────────────────
    public function test_the_ai_fills_industries_styles_and_leftover_page_types(): void
    {
        [$website, , $method] = $this->website();
        $this->fakeClaude($this->aiAnswer($method));

        app(WebsiteAutofill::class)->run($website);

        $website->refresh();
        $this->assertSame(Industry::where('slug', 'project-management')->value('id'), $website->industry_id);
        $this->assertSame(Industry::where('slug', 'developer-tools')->value('id'), $website->secondary_industry_id);
        // The made-up style is dropped, never created
        $this->assertEqualsCanonicalizing(['minimal', 'neo-brutalism'], $website->styles->pluck('slug')->all());
        $this->assertFalse(Style::where('slug', 'made-up-style')->exists());
        $this->assertSame(PageType::where('slug', 'about')->value('id'), $method->fresh()?->page_type_id);
        $this->assertSame('claude-cli', $website->autofill['driver']);
        $this->assertContains('styles', $website->autofill['fields']);
    }

    public function test_the_ai_is_not_asked_when_nothing_is_left_to_fill(): void
    {
        [$website, , $method] = $this->website();
        $method->forceFill(['page_type_id' => PageType::where('slug', 'about')->value('id')])->save();
        $website->forceFill(['industry_id' => Industry::where('slug', 'payments')->value('id'), 'secondary_industry_id' => Industry::where('slug', 'banking')->value('id')])->save();
        $website->styles()->sync([Style::where('slug', 'bold')->value('id')]);
        $this->fakeClaude([]);

        app(WebsiteAutofill::class)->run($website);

        Process::assertNothingRan();
    }

    // ──────────────────────────────────────────────
    // 3. Safety
    // ──────────────────────────────────────────────
    public function test_an_editors_values_are_kept_even_with_force(): void
    {
        [$website, , $method] = $this->website();
        $payments = Industry::where('slug', 'payments')->value('id');
        $website->forceFill(['industry_id' => $payments, 'description' => 'Written by an editor.'])->save();
        $this->fakeClaude($this->aiAnswer($method));

        app(WebsiteAutofill::class)->run($website, force: true);

        $this->assertSame($payments, $website->fresh()?->industry_id);
        $this->assertSame('Written by an editor.', $website->fresh()?->description);
    }

    public function test_force_refills_fields_auto_fill_filled_before(): void
    {
        [$website, , $method] = $this->website();
        $website->forceFill([
            'industry_id' => Industry::where('slug', 'payments')->value('id'),
            'autofill' => ['fields' => ['industry'], 'driver' => 'claude-cli'],
        ])->save();
        $this->fakeClaude($this->aiAnswer($method));

        app(WebsiteAutofill::class)->run($website, force: true);

        $this->assertSame(Industry::where('slug', 'project-management')->value('id'), $website->fresh()?->industry_id);
    }

    public function test_a_failed_ai_call_keeps_the_rule_results(): void
    {
        [$website] = $this->website();
        config(['uigarage.autofill.driver' => 'claude-cli']);
        Process::fake(['*' => Process::result('', 'not signed in', 1)]);

        $filled = app(WebsiteAutofill::class)->run($website);

        $this->assertContains('description', $filled);
        $this->assertNull($website->fresh()?->industry_id);
    }

    // ──────────────────────────────────────────────
    // 4. Drivers
    // ──────────────────────────────────────────────
    public function test_claude_runs_with_a_json_schema_and_no_tools(): void
    {
        [$website, , $method] = $this->website();
        $this->fakeClaude($this->aiAnswer($method));

        app(WebsiteAutofill::class)->run($website);

        Process::assertRan(function (PendingProcess $process) {
            $command = (array) $process->command;

            return $command[1] === '-p'
                && in_array('--json-schema', $command, true)
                && $command[array_search('--tools', $command, true) + 1] === ''
                && str_contains((string) $process->input, 'linear.app');
        });
    }

    public function test_codex_reads_its_answer_from_the_last_message_file(): void
    {
        [$website, , $method] = $this->website();
        config(['uigarage.autofill.driver' => 'codex-cli']);
        $answer = $this->aiAnswer($method);
        Process::fake(function (PendingProcess $process) use ($answer) {
            $command = (array) $process->command;
            file_put_contents($command[array_search('--output-last-message', $command, true) + 1], json_encode($answer));

            return Process::result('progress text');
        });

        app(WebsiteAutofill::class)->run($website);

        $this->assertSame(Industry::where('slug', 'project-management')->value('id'), $website->fresh()?->industry_id);
    }

    // ──────────────────────────────────────────────
    // 5. Wiring
    // ──────────────────────────────────────────────
    public function test_finishing_a_website_queues_the_auto_fill(): void
    {
        Queue::fake();
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::InReview);

        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        Queue::assertPushed(AutofillWebsiteJob::class, fn (AutofillWebsiteJob $job) => $job->websiteId === $page->website_id);
    }

    public function test_the_command_runs_rules_only_with_no_ai(): void
    {
        [$website] = $this->website();
        config(['uigarage.autofill.driver' => 'claude-cli']);
        Process::fake();

        $this->artisan('websites:autofill', ['--no-ai' => true])
            ->expectsOutputToContain('linear.app: description')
            ->assertSuccessful();

        Process::assertNothingRan();
        $this->assertNotNull($website->fresh()?->description);
    }
}
