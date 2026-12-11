<?php

/**
 * StyleGuideEditsAdminTest
 *
 * The "Style guide" tab of a website in admin: it lists what the builder
 * found, saves an editor's fixes on the website, applies them to the
 * guide at once, and a rebuild keeps them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()  - editor, a website with a built guide
 * 2. Tests    - fill, save + apply, rebuild keeps edits, no guide, tabs
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Filament\Resources\Websites\Pages\EditStyleGuide;
use App\Models\User;
use App\Models\Website;
use App\Services\StyleGuides\SpecimenCutter;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class StyleGuideEditsAdminTest extends TestCase
{
    use CreatesStyleGuideFixtures;
    use RefreshDatabase;

    private Website $website;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->mock(SpecimenCutter::class, function (MockInterface $mock) {
            $mock->shouldReceive('cut')->andReturn([]);
            $mock->shouldReceive('clear');
        });
        $this->actingAs(User::factory()->editor()->create());

        $this->website = $this->websiteWithGuideData();
        app(StyleGuideBuilder::class)->build($this->website);
    }

    // The repeater row key for an item, read from the form state.
    private function rowKey(mixed $component, string $repeater, string $key): string
    {
        foreach ($component->get("data.{$repeater}") as $rowKey => $row) {
            if (($row['key'] ?? null) === $key) {
                return (string) $rowKey;
            }
        }
        $this->fail("No {$repeater} row for {$key}");
    }

    // ──────────────────────────────────────────────
    // 2. Tests
    // ──────────────────────────────────────────────
    public function test_it_lists_what_the_builder_found(): void
    {
        $raw = $this->website->styleGuide()->firstOrFail()->rawData();

        $component = Livewire::test(EditStyleGuide::class, ['record' => $this->website->getRouteKey()])
            ->assertOk()
            ->assertSee('Text styles');

        $this->assertCount(count($raw['fonts']), $component->get('data.fonts'));
        $this->assertCount(count($raw['type_scale']), $component->get('data.type_scale'));
    }

    public function test_saved_edits_apply_to_the_guide_at_once_and_survive_a_rebuild(): void
    {
        // Arrange
        $raw = $this->website->styleGuide()->firstOrFail()->rawData();
        $role = $raw['type_scale'][0]['role'];
        $hex = strtoupper($raw['colors']['text'][0]['hex']);
        $component = Livewire::test(EditStyleGuide::class, ['record' => $this->website->getRouteKey()]);

        // Act
        $component
            ->set('data.summary', 'Hand-written summary.')
            ->set('data.brand_color', $hex)
            ->set('data.type_scale.'.$this->rowKey($component, 'type_scale', $role).'.label', 'Hero title')
            ->set('data.colors.'.$this->rowKey($component, 'colors', $hex).'.label', 'Ink')
            ->call('save')
            ->assertHasNoErrors();

        // Assert: saved on the website, applied to the guide.
        $this->website->refresh();
        $this->assertSame('Hand-written summary.', $this->website->style_guide_edits['summary']);
        $data = $this->website->styleGuide()->firstOrFail()->data;
        $this->assertSame('Hand-written summary.', $data['summary']);
        $this->assertSame('Hero title', $data['type_scale'][0]['label']);
        $this->assertSame($hex, strtoupper($data['colors']['brand'][0]['hex']));
        $this->assertSame('Ink', $data['colors']['brand'][0]['label']);

        // A rebuild measures again and keeps the fixes.
        app(StyleGuideBuilder::class)->build($this->website);
        $guide = $this->website->styleGuide()->firstOrFail();
        $this->assertSame('Hand-written summary.', $guide->data['summary']);
        $this->assertNotSame('Hand-written summary.', $guide->raw_data['summary']);
    }

    public function test_hiding_a_text_style_removes_it_from_the_page_data_only(): void
    {
        $raw = $this->website->styleGuide()->firstOrFail()->rawData();
        $role = $raw['type_scale'][0]['role'];
        $component = Livewire::test(EditStyleGuide::class, ['record' => $this->website->getRouteKey()]);

        $component
            ->set('data.type_scale.'.$this->rowKey($component, 'type_scale', $role).'.hidden', true)
            ->call('save')
            ->assertHasNoErrors();

        $guide = $this->website->styleGuide()->firstOrFail();
        $this->assertNotContains($role, array_column($guide->data['type_scale'], 'role'));
        $this->assertContains($role, array_column($guide->raw_data['type_scale'], 'role'));
        // Hidden items stay listed in admin, so they can come back.
        $this->assertTrue(collect(Livewire::test(EditStyleGuide::class, ['record' => $this->website->getRouteKey()])->get('data.type_scale'))
            ->firstWhere('key', $role)['hidden']);
    }

    public function test_an_untouched_form_saves_no_edits(): void
    {
        Livewire::test(EditStyleGuide::class, ['record' => $this->website->getRouteKey()])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->website->refresh()->style_guide_edits);
    }

    public function test_a_website_without_a_guide_says_so(): void
    {
        $website = Website::factory()->create();

        Livewire::test(EditStyleGuide::class, ['record' => $website->getRouteKey()])
            ->assertOk()
            ->assertSee('No style guide yet');
    }

    public function test_the_website_has_details_and_style_guide_tabs(): void
    {
        $this->get(route('filament.admin.resources.websites.style-guide', $this->website))
            ->assertOk()
            ->assertSee('Details')
            ->assertSee('Style guide');
    }
}
