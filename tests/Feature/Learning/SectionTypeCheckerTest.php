<?php

/**
 * SectionTypeCheckerTest
 *
 * Spec 008 story 3: the AI type check, with past fixes as examples.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture     - a page in review and one past fix on another site
 * 2. Check       - sure answers change types, examples are sent
 * 3. Guards      - editor types, unsure answers, AI off, AI failure
 * 4. Examples    - the closest fix ranks first
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Learning;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Jobs\CheckSectionTypesJob;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use App\Services\Learning\FixExamples;
use App\Services\Learning\SectionTypeChecker;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class SectionTypeCheckerTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    private Page $page;

    private Section $hero;

    private Section $quotes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
        config(['uigarage.autofill.driver' => 'claude-cli']);

        $this->page = Page::factory()->inReview()->create();
        Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 6000, 'density' => 2]);
        $type = fn (string $slug) => SectionType::where('slug', $slug)->value('id');

        $this->hero = Section::factory()->for($this->page)->create([
            'position' => 0, 'slug' => 'hero', 'section_type_id' => $type('hero'),
            'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 800]],
            'structured_data' => ['copy' => ['headings' => ['Ship faster']]],
        ]);
        $this->quotes = Section::factory()->for($this->page)->create([
            'position' => 1, 'slug' => 'features-grid', 'section_type_id' => $type('features-grid'),
            'boxes' => ['desktop' => ['x' => 0, 'y' => 800, 'width' => 1440, 'height' => 900]],
            'structured_data' => ['copy' => ['headings' => ['What our customers say']]],
        ]);

        // A fix on another page: the same kind of block was Testimonials.
        $other = Page::factory()->create();
        $fix = $other->cutEdits()->make([
            'device' => 'desktop', 'action' => SectionCutEdit::RETYPE, 'heading' => 'what customers say about us',
            'type_before' => 'features-grid', 'type_after' => 'testimonials',
            'context' => ['headings' => ['What customers say about us'], 'type' => 'features-grid', 'top_share' => 0.4],
        ]);
        $fix->save();
    }

    /** @param list<array{id: int, type: string, sure: bool}> $sections */
    private function answer(array $sections): void
    {
        Process::fake(['*' => Process::result((string) json_encode([
            'type' => 'result', 'is_error' => false, 'structured_output' => ['sections' => $sections],
        ]))]);
    }

    // ──────────────────────────────────────────────
    // 2. Check
    // ──────────────────────────────────────────────
    public function test_a_sure_answer_changes_the_type_and_the_prompt_carries_the_past_fix(): void
    {
        // Arrange
        $this->answer([
            ['id' => $this->quotes->id, 'type' => 'testimonials', 'sure' => true],
            ['id' => $this->hero->id, 'type' => 'hero', 'sure' => true],
        ]);

        // Act
        $changed = app(SectionTypeChecker::class)->check($this->page);

        // Assert
        $this->assertSame(1, $changed);
        $this->quotes->refresh();
        $this->assertSame('testimonials', $this->quotes->sectionType->slug);
        $this->assertSame(Section::TYPE_FROM_AI, $this->quotes->type_source);
        $this->assertSame('testimonials', $this->quotes->slug);
        Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->input, 'editor_chose')
            && str_contains((string) $process->input, 'What customers say about us')
            && str_contains((string) $process->input, 'What our customers say'));
    }

    // ──────────────────────────────────────────────
    // 3. Guards
    // ──────────────────────────────────────────────
    public function test_editor_types_and_unsure_answers_are_left_alone(): void
    {
        $this->hero->update(['type_source' => Section::TYPE_FROM_EDITOR]);
        $this->answer([
            ['id' => $this->hero->id, 'type' => 'navbar', 'sure' => true],
            ['id' => $this->quotes->id, 'type' => 'testimonials', 'sure' => false],
        ]);

        $this->assertSame(0, app(SectionTypeChecker::class)->check($this->page));
        $this->assertSame('hero', $this->hero->refresh()->sectionType->slug);
        $this->assertSame('features-grid', $this->quotes->refresh()->sectionType->slug);
        Process::assertRan(fn (PendingProcess $process) => ! str_contains((string) $process->input, '"id": '.$this->hero->id.','));
    }

    public function test_a_failed_ai_call_changes_nothing(): void
    {
        Process::fake(['*' => Process::result('', 'not signed in', 1)]);

        $this->assertSame(0, app(SectionTypeChecker::class)->check($this->page));
        $this->assertSame('features-grid', $this->quotes->refresh()->sectionType->slug);
    }

    public function test_the_check_is_queued_after_a_station_result_only_when_the_ai_is_on(): void
    {
        Queue::fake();
        $headers = $this->stationHeaders();

        config(['uigarage.autofill.driver' => 'none']);
        $off = $this->claimedPage();
        $this->postJson("/api/station/pages/{$off->id}/result", $this->validResult(), $headers)->assertOk();
        Queue::assertNotPushed(CheckSectionTypesJob::class);

        config(['uigarage.autofill.driver' => 'claude-cli', 'uigarage.type_check.enabled' => false]);
        $this->assertFalse(app(SectionTypeChecker::class)->isEnabled());

        config(['uigarage.type_check.enabled' => true]);
        $off->forceFill(['status' => PageStatus::Capturing])->save();
        $this->postJson("/api/station/pages/{$off->id}/result", $this->validResult(), $headers)->assertOk();
        Queue::assertPushed(CheckSectionTypesJob::class, fn (CheckSectionTypesJob $job) => $job->pageId === $off->id);
    }

    // ──────────────────────────────────────────────
    // 4. Examples
    // ──────────────────────────────────────────────
    public function test_the_closest_fix_ranks_first(): void
    {
        $page = Page::factory()->create();
        $far = $page->cutEdits()->make([
            'device' => 'desktop', 'action' => SectionCutEdit::RETYPE, 'heading' => 'acme',
            'type_before' => 'hero', 'type_after' => 'navbar',
            'context' => ['headings' => ['Acme'], 'type' => 'hero', 'top_share' => 0.0],
        ]);
        $far->save();

        $examples = app(FixExamples::class)->closest([['type' => 'features-grid', 'headings' => ['What our customers say'], 'top_share' => 0.5]], 1);

        $this->assertCount(1, $examples);
        $this->assertSame('testimonials', $examples[0]['is']);
    }
}
