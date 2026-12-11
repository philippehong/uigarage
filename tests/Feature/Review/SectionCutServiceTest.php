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
    private function apply(array $rows, Device $device = Device::Desktop): array
    {
        return app(SectionCutService::class)->apply($this->page, $device, $rows, User::factory()->editor()->create());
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
        $this->assertSame(['moved' => 2, 'split' => 0, 'merged' => 0], $result);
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

        $this->assertSame(['moved' => 0, 'split' => 0, 'merged' => 0], $result);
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
        $this->assertStringContainsString('Moved 2, split 1, merged 1.', $lessons);
        $this->assertStringContainsString('merged section "company" into the one above', $lessons);
        $this->assertStringContainsString('split section "trusted by teams" at 1400 px', $lessons);
        $this->assertStringContainsString('moved the top of section "trusted by teams" by +60 px', $lessons);
        File::delete($path);
    }
}
