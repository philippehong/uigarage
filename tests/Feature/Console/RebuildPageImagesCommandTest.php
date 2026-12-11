<?php

/**
 * RebuildPageImagesCommandTest
 *
 * pages:rebuild-images builds tiles for published pages only and never
 * changes a page's status (spec 002, research R3).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_it_rebuilds_published_pages_only
 * 2. test_a_failing_page_is_reported_and_the_rest_run
 * 3. test_it_rebuilds_section_images_of_public_sections
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Console;

use App\Enums\PageStatus;
use App\Exceptions\PublishImagesException;
use App\Models\Page;
use App\Models\Section;
use App\Services\Publishing\PageImageBuilder;
use App\Services\Publishing\SectionImageBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class RebuildPageImagesCommandTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Published only
    // ──────────────────────────────────────────────
    public function test_it_rebuilds_published_pages_only(): void
    {
        // Arrange
        $published = Page::factory()->published()->create();
        $inReview = Page::factory()->inReview()->create();
        $images = ['desktop' => ['width' => 1440, 'height' => 900, 'tiles' => [['path' => 'a.avif', 'top' => 0, 'height' => 900]], 'card' => 'c.avif']];
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn($images));

        // Act
        $this->artisan('pages:rebuild-images')->assertSuccessful();

        // Assert
        $this->assertSame($images, $published->fresh()?->images);
        $this->assertSame(PageStatus::Published, $published->fresh()?->status);
        $this->assertNull($inReview->fresh()?->images);
        $this->assertSame(PageStatus::InReview, $inReview->fresh()?->status);
    }

    // ──────────────────────────────────────────────
    // 2. Failures
    // ──────────────────────────────────────────────
    public function test_a_failing_page_is_reported_and_the_rest_run(): void
    {
        // Arrange
        $bad = Page::factory()->published()->create();
        $good = Page::factory()->published()->create();
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andReturnUsing(
            fn (Page $page) => $page->is($bad) ? throw new PublishImagesException('Master missing') : ['desktop' => ['width' => 1, 'height' => 1, 'tiles' => []]],
        ));

        // Act + Assert
        $this->artisan('pages:rebuild-images')->assertFailed();
        $this->assertNull($bad->fresh()?->images);
        $this->assertNotNull($good->fresh()?->images);
    }

    // ──────────────────────────────────────────────
    // 3. Section images
    // ──────────────────────────────────────────────
    // Spec 004 swapped the watermark for a footer bar, so already published
    // sections need new images too. Hidden sections never get any.
    public function test_it_rebuilds_section_images_of_public_sections(): void
    {
        // Arrange
        $page = Page::factory()->published()->create();
        $visible = Section::factory()->published()->for($page)->create(['position' => 1]);
        $hidden = Section::factory()->for($page)->create(['position' => 2, 'is_hidden' => true]);
        $images = ['desktop' => ['thumb' => 't.avif', 'large' => 'l.avif']];
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andReturn([]));
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn([
            $visible->id => $images,
            $hidden->id => $images,
        ]));

        // Act
        $this->artisan('pages:rebuild-images')->assertSuccessful();

        // Assert
        $this->assertSame($images, $visible->fresh()?->images);
        $this->assertNull($hidden->fresh()?->images);
    }
}
