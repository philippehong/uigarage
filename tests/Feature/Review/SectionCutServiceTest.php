<?php

/**
 * SectionCutServiceTest
 *
 * Saving cut lines from the review screen's cut editor (spec 007): moving
 * a line, splitting a section, merging two, every refusal, renumbering
 * and the log that review:lessons reads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture    - a page in review with 3 sections on desktop and mobile
 * 2. Move       - boxes change on this device only, logged
 * 3. Split      - new section typed like its source, flagged unsure
 * 4. Merge      - box folded up, section kept or deleted
 * 5. Refusals   - nothing is saved
 * 6. review:lessons - the "Cut fixes" part
 * 7. Add        - a section drawn over an area no section covered
 * 8. Remove     - deleted on purpose, area left uncovered
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Review;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\InvalidSectionCutsException;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use App\Models\User;
use App\Services\Review\SectionCutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SectionCutServiceTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    // Desktop: hero 0-800, features 800-2000, footer 2000-2400 (page 4000).
    // Mobile: the same three sections, stacked differently.
    private Page $page;

    /** @var list<Section> */
    private array $sections;

    protected function setUp(): void
    {
        parent::setUp();

        $this->page = Page::factory()->inReview()->create();
        Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 8000, 'density' => 2, 'css_width' => 1440]);
        Capture::factory()->for($this->page)->create(['device' => Device::Mobile, 'height' => 18000, 'density' => 3, 'css_width' => 390]);

        $hero = SectionType::factory()->create(['slug' => 'hero', 'name' => 'Hero']);
        $features = SectionType::factory()->create(['slug' => 'features', 'name' => 'Features']);
        $footer = SectionType::factory()->create(['slug' => 'footer', 'name' => 'Footer']);

        $make = fn (int $position, SectionType $type, int $y, int $height, int $mobileY, int $mobileHeight, string $heading) => Section::factory()->for($this->page)->create([
            'position' => $position,
            'slug' => $type->slug,
            'section_type_id' => $type->id,
            'boxes' => [
                'desktop' => ['x' => 0, 'y' => $y, 'width' => 1440, 'height' => $height],
                'mobile' => ['x' => 0, 'y' => $mobileY, 'width' => 390, 'height' => $mobileHeight],
            ],
            'structured_data' => ['copy' => ['headings' => [$heading]]],
        ]);

        $this->sections = [
            $make(0, $hero, 0, 800, 0, 1500, 'Build faster'),
            $make(1, $features, 800, 1200, 1500, 3000, 'Trusted by teams'),
            $make(2, $footer, 2000, 400, 4500, 1000, 'Company'),
        ];
    }

    /** @param list<array{id?: int|null, split_from?: int|null, top: int, bottom: int}> $rows */
    private function apply(array $rows, Device $device = Device::Desktop, array $removed = []): array
    {
        return app(SectionCutService::class)->apply($this->page, $device, $rows, User::factory()->editor()->create(), $removed);
    }

    private function row(int $index, int $top, int $bottom): array
    {
        return ['id' => $this->sections[$index]->id, 'split_from' => null, 'top' => $top, 'bottom' => $bottom];
    }

    // ──────────────────────────────────────────────
    // 2. Move
    // ──────────────────────────────────────────────
    public function test_moving_a_line_changes_both_sections_on_this_device_only(): void
    {
        // Act - the hero/features line moves from 800 down to 860
        $result = $this->apply([$this->row(0, 0, 860), $this->row(1, 860, 2000), $this->row(2, 2000, 2400)]);

        // Assert
        [$hero, $features] = [$this->sections[0]->refresh(), $this->sections[1]->refresh()];
        $this->assertSame(['moved' => 2, 'split' => 0, 'added' => 0, 'merged' => 0, 'removed' => 0], $result);
        $this->assertSame(['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 860], $hero->boxes['desktop']);
        $this->assertSame(['x' => 0, 'y' => 860, 'width' => 1440, 'height' => 1140], $features->boxes['desktop']);
        $this->assertSame(1500, $hero->boxes['mobile']['height']);

        $log = SectionCutEdit::query()->where('section_id', $features->id)->sole();
        $this->assertSame(SectionCutEdit::MOVE, $log->action);
        $this->assertSame('trusted by teams', $log->heading);
        $this->assertSame(['y' => 800, 'height' => 1200], $log->box_before);
        $this->assertSame(['y' => 860, 'height' => 1140], $log->box_after);
        $this->assertNotNull($log->user_id);
    }

    public function test_saving_the_same_lines_changes_nothing(): void
    {
        $result = $this->apply([$this->row(0, 0, 800), $this->row(1, 800, 2000), $this->row(2, 2000, 2400)]);

        $this->assertSame(['moved' => 0, 'split' => 0, 'added' => 0, 'merged' => 0, 'removed' => 0], $result);
        $this->assertSame(0, SectionCutEdit::query()->count());
    }

    // ──────────────────────────────────────────────
    // 3. Split
    // ──────────────────────────────────────────────
    public function test_a_split_creates_a_section_typed_like_its_source(): void
    {
        // Act - features is cut in two at 1400
        $this->apply([
            $this->row(0, 0, 800),
            $this->row(1, 800, 1400),
            ['id' => null, 'split_from' => $this->sections[1]->id, 'top' => 1400, 'bottom' => 2000],
            $this->row(2, 2000, 2400),
        ]);

        // Assert - four sections in page order, the new one on desktop only
        $sections = $this->page->sections()->get();
        $this->assertSame(['hero', 'features', 'features-2', 'footer'], $sections->pluck('slug')->all());
        $this->assertSame([0, 1, 2, 3], $sections->pluck('position')->all());

        $added = $sections[2];
        $this->assertSame($this->sections[1]->section_type_id, $added->section_type_id);
        $this->assertSame(['desktop' => ['x' => 0, 'y' => 1400, 'width' => 1440, 'height' => 600]], $added->boxes);
        $this->assertSame(['section_type'], $added->low_confidence_fields);
        $this->assertNull($added->title);
        $this->assertSame(SectionCutEdit::SPLIT, SectionCutEdit::query()->where('section_id', $added->id)->sole()->action);
    }

    // ──────────────────────────────────────────────
    // 4. Merge
    // ──────────────────────────────────────────────
    public function test_a_merge_keeps_the_upper_section_and_the_lower_one_keeps_its_other_devices(): void
    {
        // Act - the features/footer line is removed on desktop
        $result = $this->apply([$this->row(0, 0, 800), $this->row(1, 800, 2400)]);

        // Assert
        $this->assertSame(1, $result['merged']);
        $this->assertSame(1600, $this->sections[1]->refresh()->boxes['desktop']['height']);
        $footer = $this->sections[2]->refresh();
        $this->assertSame(['mobile'], array_keys($footer->boxes));
        $log = SectionCutEdit::query()->where('action', SectionCutEdit::MERGE)->sole();
        $this->assertSame('company', $log->heading);
        $this->assertSame(['y' => 800, 'height' => 1600], $log->box_after);
    }

    public function test_a_merged_section_with_no_box_left_is_deleted(): void
    {
        // Arrange - remove the footer from mobile first
        $this->apply([$this->row(0, 0, 1500), $this->row(1, 1500, 5500)], Device::Mobile);

        // Act - and from desktop
        $this->apply([$this->row(0, 0, 800), $this->row(1, 800, 2400)]);

        // Assert
        $this->assertNull(Section::query()->find($this->sections[2]->id));
        $this->assertSame(['hero', 'features'], $this->page->sections()->pluck('slug')->all());
        $this->assertSame(2, SectionCutEdit::query()->where('action', SectionCutEdit::MERGE)->count());
    }

    // ──────────────────────────────────────────────
    // 5. Refusals
    // ──────────────────────────────────────────────
    /** @return array<string, array{0: callable}> */
    public static function badLists(): array
    {
        return [
            'overlap' => [fn (self $test) => [$test->row(0, 0, 900), $test->row(1, 800, 2000), $test->row(2, 2000, 2400)]],
            'too short' => [fn (self $test) => [$test->row(0, 0, 10), $test->row(1, 10, 2000), $test->row(2, 2000, 2400)]],
            'outside the image' => [fn (self $test) => [$test->row(0, 0, 800), $test->row(1, 800, 2000), $test->row(2, 2000, 4100)]],
            'same section twice' => [fn (self $test) => [$test->row(0, 0, 800), $test->row(0, 800, 2000), $test->row(2, 2000, 2400)]],
            'removed and covered by nobody' => [fn (self $test) => [$test->row(0, 0, 800), $test->row(2, 2000, 2400)]],
            'empty' => [fn (self $test) => []],
            'unreadable row' => [fn (self $test) => [['id' => 'abc', 'top' => 0, 'bottom' => 10]]],
            'id and split_from together' => [fn (self $test) => [[...$test->row(0, 0, 2400), 'split_from' => $test->sections[0]->id]]],
        ];
    }

    #[DataProvider('badLists')]
    public function test_a_bad_list_saves_nothing(callable $rows): void
    {
        // Act
        try {
            $this->apply($rows($this));
            $this->fail('The list should have been refused.');
        } catch (InvalidSectionCutsException) {
            // Expected
        }

        // Assert
        $this->assertSame(800, $this->sections[0]->refresh()->boxes['desktop']['height']);
        $this->assertSame(3, $this->page->sections()->count());
        $this->assertSame(0, SectionCutEdit::query()->count());
    }

    public function test_a_section_of_another_page_is_refused(): void
    {
        $other = Section::factory()->create();

        $this->expectException(InvalidSectionCutsException::class);
        $this->apply([['id' => $other->id, 'top' => 0, 'bottom' => 800], $this->row(1, 800, 2000), $this->row(2, 2000, 2400)]);
    }

    public function test_a_page_out_of_review_is_refused(): void
    {
        $this->page->forceFill(['status' => PageStatus::Published])->save();

        $this->expectException(InvalidSectionCutsException::class);
        $this->apply([$this->row(0, 0, 860), $this->row(1, 860, 2000), $this->row(2, 2000, 2400)]);
    }

    public function test_a_device_without_screenshot_is_refused(): void
    {
        $this->expectException(InvalidSectionCutsException::class);
        $this->apply([$this->row(0, 0, 800)], Device::Tablet);
    }

    // ──────────────────────────────────────────────
    // 6. review:lessons
    // ──────────────────────────────────────────────
    public function test_review_lessons_lists_cut_fixes(): void
    {
        // Arrange - one move, one split, one merge
        $this->apply([
            $this->row(0, 0, 860),
            $this->row(1, 860, 1400),
            ['id' => null, 'split_from' => $this->sections[1]->id, 'top' => 1400, 'bottom' => 2400],
        ]);
        $path = storage_path('framework/testing/review-lessons-cuts.md');

        // Act
        $this->artisan('review:lessons', ['--output' => $path])->assertSuccessful();

        // Assert
        $lessons = File::get($path);
        $this->assertStringContainsString('## Cut fixes', $lessons);
        $this->assertStringContainsString('Moved 2, split 1, merged 1, added 0, removed 0.', $lessons);
        $this->assertStringContainsString('merged section "company" into the one above', $lessons);
        $this->assertStringContainsString('split section "trusted by teams" at 1400 px', $lessons);
        $this->assertStringContainsString('moved the top of section "trusted by teams" by +60 px', $lessons);
        File::delete($path);
    }

    // ──────────────────────────────────────────────
    // 7. Add
    // ──────────────────────────────────────────────
    // The station missed the menu bar: the hero starts at 60 on desktop.
    private function missMenuBar(): SectionType
    {
        $this->sections[0]->forceFill(['boxes' => [...$this->sections[0]->boxes, 'desktop' => ['x' => 0, 'y' => 60, 'width' => 1440, 'height' => 740]]])->save();

        return SectionType::factory()->create(['slug' => 'navbar', 'name' => 'Navbar']);
    }

    public function test_an_added_section_covers_the_gap_with_the_picked_type(): void
    {
        // Arrange
        $navbar = $this->missMenuBar();

        // Act
        $result = $this->apply([
            ['id' => null, 'split_from' => null, 'section_type_id' => $navbar->id, 'top' => 0, 'bottom' => 60],
            $this->row(0, 60, 800), $this->row(1, 800, 2000), $this->row(2, 2000, 2400),
        ]);

        // Assert - full width, first on the page, type trusted, logged
        $this->assertSame(['moved' => 0, 'split' => 0, 'added' => 1, 'merged' => 0, 'removed' => 0], $result);
        $added = $this->page->sections()->where('section_type_id', $navbar->id)->sole();
        $this->assertSame(['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 60]], $added->boxes);
        $this->assertSame(0, $added->position);
        $this->assertSame('navbar', $added->slug);
        $this->assertSame([], $added->low_confidence_fields ?? []);
        $this->assertSame(1, $this->sections[0]->refresh()->position);

        $log = SectionCutEdit::query()->where('section_id', $added->id)->sole();
        $this->assertSame(SectionCutEdit::ADD, $log->action);
        $this->assertNull($log->box_before);
        $this->assertSame(['y' => 0, 'height' => 60], $log->box_after);
    }

    public function test_an_added_section_without_a_type_or_with_an_unknown_one_is_refused(): void
    {
        $this->missMenuBar();
        $rest = [$this->row(0, 60, 800), $this->row(1, 800, 2000), $this->row(2, 2000, 2400)];

        foreach ([null, 999_999] as $typeId) {
            try {
                $this->apply([['id' => null, 'split_from' => null, 'section_type_id' => $typeId, 'top' => 0, 'bottom' => 60], ...$rest]);
                $this->fail('The added section should have been refused.');
            } catch (InvalidSectionCutsException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }

        $this->assertSame(3, $this->page->sections()->count());
        $this->assertSame(0, SectionCutEdit::query()->count());
    }

    public function test_review_lessons_lists_added_sections(): void
    {
        // Arrange
        $navbar = $this->missMenuBar();
        $this->apply([
            ['id' => null, 'split_from' => null, 'section_type_id' => $navbar->id, 'top' => 0, 'bottom' => 60],
            $this->row(0, 60, 800), $this->row(1, 800, 2000), $this->row(2, 2000, 2400),
        ]);
        $path = storage_path('framework/testing/review-lessons-added.md');

        // Act
        $this->artisan('review:lessons', ['--output' => $path])->assertSuccessful();

        // Assert
        $lessons = File::get($path);
        $this->assertStringContainsString('added 1, removed 0.', $lessons);
        $this->assertStringContainsString('added a missed section at 0 px, 60 px tall', $lessons);
        File::delete($path);
    }

    // ──────────────────────────────────────────────
    // 8. Remove
    // ──────────────────────────────────────────────
    public function test_a_removed_section_leaves_a_gap_and_keeps_its_other_devices(): void
    {
        // Act - features removed on desktop, hero and footer untouched
        $result = $this->apply([$this->row(0, 0, 800), $this->row(2, 2000, 2400)], removed: [$this->sections[1]->id]);

        // Assert - no box on desktop any more, mobile kept, logged
        $this->assertSame(1, $result['removed']);
        $this->assertSame(0, $result['merged']);
        $features = $this->sections[1]->refresh();
        $this->assertArrayNotHasKey('desktop', $features->boxes);
        $this->assertArrayHasKey('mobile', $features->boxes);
        $this->assertSame(800, $this->sections[0]->refresh()->boxes['desktop']['height']);

        $log = SectionCutEdit::query()->where('section_id', $features->id)->sole();
        $this->assertSame(SectionCutEdit::REMOVE, $log->action);
        $this->assertSame(['y' => 800, 'height' => 1200], $log->box_before);
        $this->assertNull($log->box_after);
    }

    public function test_a_removed_id_that_is_still_in_the_list_is_refused(): void
    {
        $this->expectException(InvalidSectionCutsException::class);
        $this->apply([$this->row(0, 0, 800), $this->row(1, 800, 2000), $this->row(2, 2000, 2400)], removed: [$this->sections[1]->id]);
    }

    public function test_delete_section_removes_it_on_every_device_and_renumbers(): void
    {
        // Act
        app(SectionCutService::class)->deleteSection($this->page, $this->sections[1]->id, null);

        // Assert
        $this->assertNull(Section::query()->find($this->sections[1]->id));
        $this->assertSame(1, $this->sections[2]->refresh()->position);
        $this->assertSame(2, SectionCutEdit::query()->where('action', SectionCutEdit::REMOVE)->count());
    }

    public function test_delete_section_is_refused_out_of_review(): void
    {
        $this->page->forceFill(['status' => PageStatus::Published])->save();

        $this->expectException(InvalidSectionCutsException::class);
        app(SectionCutService::class)->deleteSection($this->page, $this->sections[1]->id, null);
    }
}
