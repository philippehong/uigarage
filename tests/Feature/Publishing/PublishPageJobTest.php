<?php

/**
 * PublishPageJobTest
 *
 * Publishing: images first, then published_at, only from approved, and a
 * failure keeps the page approved with a reason. One test runs the real
 * sharp script on a generated master.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_it_publishes_an_approved_page_with_real_images
 * 2. test_hidden_sections_are_never_published
 * 3. test_it_skips_pages_that_are_not_approved
 * 4. test_a_failure_keeps_the_page_approved_with_a_reason
 * 5. test_publishing_twice_rewrites_the_same_files
 * 6. test_a_page_image_failure_publishes_nothing
 * 7. Website status - queued or capturing is kept
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Publishing;

use App\Enums\Device;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\PublishImagesException;
use App\Jobs\PublishPageJob;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Services\Publishing\PageImageBuilder;
use App\Services\Publishing\SectionImageBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublishPageJobTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('masters');
        Storage::fake('public');

        $this->page = Page::factory()->approved()->create();
        // Captured and reviewed: the station is done with this website.
        $this->page->website->forceFill(['status' => WebsiteStatus::InReview])->save();
        Capture::factory()->for($this->page)->create([
            'device' => Device::Desktop,
            'master_path' => 'sites/1/pages/1/captures/desktop/master.png',
            'width' => 400,
            'height' => 600,
            'css_width' => 1440,
            'density' => 2,
        ]);
    }

    // ──────────────────────────────────────────────
    // 1. Real images
    // ──────────────────────────────────────────────
    // Uses the real Node script, so it is skipped where node or sharp is
    // missing (a PHP-only CI image).
    public function test_it_publishes_an_approved_page_with_real_images(): void
    {
        // Arrange - a tiny real PNG master
        if (! is_dir(base_path('node_modules/sharp')) || Process::run(['node', '--version'])->failed()) {
            $this->markTestSkipped('node and sharp are needed for the real image script.');
        }
        $png = imagecreatetruecolor(400, 600);
        ob_start();
        imagepng($png);
        Storage::disk('masters')->put('sites/1/pages/1/captures/desktop/master.png', (string) ob_get_clean());
        $section = Section::factory()->for($this->page)->create([
            'boxes' => ['desktop' => ['x' => 0, 'y' => 20, 'width' => 200, 'height' => 100]],
        ]);

        // Act
        PublishPageJob::dispatchSync($this->page->id);

        // Assert
        $section->refresh();
        $this->assertNotNull($section->published_at);
        $large = $section->imagePath(Device::Desktop, 'large');
        $this->assertNotNull($large);
        Storage::disk('public')->assertExists($large);
        $this->assertStringEndsWith('.avif', $large);
        $this->assertSame(PageStatus::Published, $this->page->fresh()?->status);
        $tile = $this->page->fresh()?->imagesFor(Device::Desktop)['tiles'][0]['path'] ?? null;
        $this->assertNotNull($tile);
        Storage::disk('public')->assertExists($tile);
        Storage::disk('public')->assertExists("sites/{$this->page->website_id}/pages/{$this->page->id}/card.avif");
        $this->assertSame(WebsiteStatus::Published, $this->page->website->fresh()?->status);
    }

    // ──────────────────────────────────────────────
    // 2. Hidden sections
    // ──────────────────────────────────────────────
    public function test_hidden_sections_are_never_published(): void
    {
        // Arrange - a fake builder so this test needs no Node
        $visible = Section::factory()->for($this->page)->create();
        $hidden = Section::factory()->for($this->page)->create(['is_hidden' => true]);
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn([
            $visible->id => ['desktop' => ['thumb' => 'a.avif', 'large' => 'b.avif']],
        ]));
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn([
            'desktop' => ['width' => 1440, 'height' => 300, 'tiles' => [['path' => 't.avif', 'top' => 0, 'height' => 300]], 'card' => 'c.avif'],
        ]));

        // Act
        PublishPageJob::dispatchSync($this->page->id);

        // Assert
        $this->assertNotNull($visible->fresh()?->published_at);
        $this->assertNull($hidden->fresh()?->published_at);
        $this->assertSame('t.avif', $this->page->fresh()?->imagesFor(Device::Desktop)['tiles'][0]['path'] ?? null);
    }

    // ──────────────────────────────────────────────
    // 3. Not approved
    // ──────────────────────────────────────────────
    public function test_it_skips_pages_that_are_not_approved(): void
    {
        $page = Page::factory()->inReview()->create();
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldNotReceive('build'));

        PublishPageJob::dispatchSync($page->id);

        $this->assertSame(PageStatus::InReview, $page->fresh()?->status);
        $this->assertNull($page->fresh()?->published_at);
    }

    // ──────────────────────────────────────────────
    // 4. Failure
    // ──────────────────────────────────────────────
    public function test_a_failure_keeps_the_page_approved_with_a_reason(): void
    {
        // Arrange
        Section::factory()->for($this->page)->create();
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andThrow(new PublishImagesException('disk full')));
        $job = new PublishPageJob($this->page->id);

        // Act - what the queue does after the last try
        try {
            $job->handle(app(SectionImageBuilder::class), app(PageImageBuilder::class));
        } catch (PublishImagesException $e) {
            $job->failed($e);
        }

        // Assert
        $page = $this->page->fresh();
        $this->assertSame(PageStatus::Approved, $page?->status);
        $this->assertSame(FailureReason::PublishFailed, $page?->failure_reason);
        $this->assertSame('disk full', $page?->failure_message);
        $this->assertNull($page?->published_at);
    }

    // ──────────────────────────────────────────────
    // 5. Builder paths
    // ──────────────────────────────────────────────
    public function test_publishing_twice_rewrites_the_same_files(): void
    {
        // Arrange - fake the script: it "writes" each output file
        Storage::disk('masters')->put('sites/1/pages/1/captures/desktop/master.png', 'png');
        $section = Section::factory()->for($this->page)->create();
        Process::fake(function ($process) {
            $input = json_decode((string) $process->input, true);
            foreach ($input['crops'] as $crop) {
                foreach ($crop['outputs'] as $output) {
                    file_put_contents($output['path'], 'avif');
                }
            }

            return Process::result(output: '{"outputs":[]}');
        });
        $builder = app(SectionImageBuilder::class);

        // Act
        $first = $builder->build($this->page);
        $second = $builder->build($this->page->fresh() ?? $this->page);

        // Assert
        $this->assertSame($first, $second);
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $this->assertSame(
            "sites/{$this->page->website_id}/pages/{$this->page->id}/sections/{$section->id}/desktop-thumb.avif",
            $first[$section->id]['desktop']['thumb'],
        );
    }

    // ──────────────────────────────────────────────
    // 6. Page images fail
    // ──────────────────────────────────────────────
    // Tiles are built before the transaction, so a tile failure leaves
    // the page approved with nothing published (spec 002 data-model).
    public function test_a_page_image_failure_publishes_nothing(): void
    {
        // Arrange
        $section = Section::factory()->for($this->page)->create();
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andReturn([]));
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andThrow(new PublishImagesException('tile failed')));

        // Act
        $this->expectException(PublishImagesException::class);

        try {
            PublishPageJob::dispatchSync($this->page->id);
        } finally {
            // Assert
            $this->assertSame(PageStatus::Approved, $this->page->fresh()?->status);
            $this->assertNull($this->page->fresh()?->images);
            $this->assertNull($section->fresh()?->published_at);
        }
    }

    // ──────────────────────────────────────────────
    // 7. Website status
    // ──────────────────────────────────────────────
    // Publishing one page while the station is queued for (a retake) or
    // capturing the same website must not take that work away.
    /** @return array<string, array{0: WebsiteStatus, 1: WebsiteStatus}> */
    public static function websiteStatuses(): array
    {
        return [
            'queued for a retake stays queued' => [WebsiteStatus::Queued, WebsiteStatus::Queued],
            'capturing stays capturing' => [WebsiteStatus::Capturing, WebsiteStatus::Capturing],
            'in review becomes published' => [WebsiteStatus::InReview, WebsiteStatus::Published],
        ];
    }

    #[DataProvider('websiteStatuses')]
    public function test_publishing_keeps_a_website_the_station_is_working_on(WebsiteStatus $before, WebsiteStatus $after): void
    {
        // Arrange
        $website = $this->page->website;
        $website->forceFill(['status' => $before])->save();
        Section::factory()->for($this->page)->create();
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andReturn([]));
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->andReturn([]));

        // Act
        PublishPageJob::dispatchSync($this->page->id);

        // Assert
        $this->assertSame(PageStatus::Published, $this->page->fresh()?->status);
        $this->assertSame($after, $website->fresh()?->status);
        $this->assertNotNull($website->fresh()?->published_at);
    }
}
