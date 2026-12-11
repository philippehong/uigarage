<?php

/**
 * CutEditorScreenTest
 *
 * The cut editor on the review screen (spec 007): where "Edit cuts"
 * shows, and that ReviewPage::saveCuts() saves through the service while
 * keeping the editor's unsaved form edits.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture        - a page in review with two sections on desktop
 * 2. Edit button    - in review only; the served script matches its source
 * 3. saveCuts()     - saves, keeps form edits, adds the new card
 * 4. Refusals       - bad device, bad list, page out of review
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CutEditorScreenTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    private Page $page;

    private Section $hero;

    private Section $features;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->editor()->create());
        $this->page = Page::factory()->inReview()->create();
        Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 6000, 'density' => 2]);
        $this->hero = Section::factory()->for($this->page)->create(['position' => 0, 'title' => 'Hero', 'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 800]]]);
        $this->features = Section::factory()->for($this->page)->create(['position' => 1, 'title' => 'Features', 'boxes' => ['desktop' => ['x' => 0, 'y' => 800, 'width' => 1440, 'height' => 1200]]]);
    }

    // ──────────────────────────────────────────────
    // 2. Edit button
    // ──────────────────────────────────────────────
    public function test_a_page_in_review_shows_the_cut_editor(): void
    {
        Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()])
            ->assertSee('Edit cuts')
            ->assertSee('cutEditor(', false)
            ->assertSee('cut-editor.js', false);
    }

    public function test_the_published_editor_script_matches_its_source(): void
    {
        // public/ holds the copy Filament serves; run `php artisan filament:assets` after editing the source.
        $this->assertFileEquals(resource_path('js/filament/cut-editor.js'), public_path('js/app/components/cut-editor.js'));
    }

    public function test_a_published_page_has_no_cut_editor(): void
    {
        $this->page->forceFill(['status' => PageStatus::Published])->save();

        Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()])
            ->assertDontSee('Edit cuts');
    }

    // ──────────────────────────────────────────────
    // 3. saveCuts()
    // ──────────────────────────────────────────────
    public function test_saving_cuts_keeps_unsaved_form_edits_and_adds_the_new_section(): void
    {
        // Arrange - an unsaved name change on the hero card
        $component = Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()]);
        $heroKey = collect($component->get('data.sections'))->search(fn ($item) => (int) $item['id'] === $this->hero->id);
        $component->set("data.sections.{$heroKey}.title", 'Unsaved name');

        // Act - move the line to 900 and split features at 1500
        $component->call('saveCuts', 'desktop', [
            ['id' => $this->hero->id, 'split_from' => null, 'top' => 0, 'bottom' => 900],
            ['id' => $this->features->id, 'split_from' => null, 'top' => 900, 'bottom' => 1500],
            ['id' => null, 'split_from' => $this->features->id, 'top' => 1500, 'bottom' => 2000],
        ])->assertReturned(true);

        // Assert - saved in the database
        $this->assertSame(900, $this->hero->refresh()->boxes['desktop']['height']);
        $this->assertSame(3, $this->page->sections()->count());

        // Assert - the form has three cards and kept the unsaved name
        $items = collect($component->get('data.sections'));
        $this->assertCount(3, $items);
        $this->assertSame('Unsaved name', $items->firstWhere('id', $this->hero->id)['title']);
        $this->assertSame('Hero', $this->hero->title);
    }

    // ──────────────────────────────────────────────
    // 4. Refusals
    // ──────────────────────────────────────────────
    public function test_a_bad_list_is_refused_and_nothing_changes(): void
    {
        Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()])
            ->call('saveCuts', 'desktop', [
                ['id' => $this->hero->id, 'top' => 0, 'bottom' => 1000],
                ['id' => $this->features->id, 'top' => 900, 'bottom' => 2000],
            ])
            ->assertReturned(false)
            ->assertNotified('Could not save the cuts');

        $this->assertSame(800, $this->hero->refresh()->boxes['desktop']['height']);
    }

    public function test_an_unknown_device_is_refused(): void
    {
        Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()])
            ->call('saveCuts', 'watch', [])
            ->assertReturned(false);
    }

    // ──────────────────────────────────────────────
    // 5. Remove and delete
    // ──────────────────────────────────────────────
    public function test_removing_a_section_in_the_editor_leaves_its_area_uncovered(): void
    {
        Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()])
            ->call('saveCuts', 'desktop', [
                ['id' => $this->hero->id, 'split_from' => null, 'top' => 0, 'bottom' => 800],
            ], [$this->features->id])
            ->assertReturned(true)
            ->assertNotified('Cuts saved.');

        $this->assertNull(Section::query()->find($this->features->id));
        $this->assertSame(800, $this->hero->refresh()->boxes['desktop']['height']);
    }

    public function test_delete_section_on_a_card_removes_it_and_its_card(): void
    {
        $component = Livewire::test(ReviewPage::class, ['record' => $this->page->getRouteKey()]);
        $key = collect($component->get('data.sections'))->search(fn ($item) => (int) $item['id'] === $this->features->id);

        $component->callAction(TestAction::make('deleteSection')->schemaComponent("sections.{$key}.sectionActions"))
            ->assertNotified('Section deleted.');

        $this->assertNull(Section::query()->find($this->features->id));
        $this->assertSame([$this->hero->id], collect($component->get('data.sections'))->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
    }
}
