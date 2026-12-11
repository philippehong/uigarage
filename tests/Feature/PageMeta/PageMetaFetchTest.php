<?php

/**
 * PageMetaFetchTest
 *
 * The OG image copy and the meta backfill (spec 006, US6), with the Node
 * scripts faked.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. OgImageFetcher  - stores an AVIF copy, keeps nothing for a bad image,
 *                      removes the copy when the site dropped its image
 * 2. PageMetaFetcher - stores tags, guesses a missing type, keeps an editor's
 * 3. Command         - only pages not read yet, copies OG images
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PageMeta;

use App\Enums\PageStatus;
use App\Exceptions\PageMetaException;
use App\Models\Page;
use App\Models\PageType;
use App\Services\PageMeta\OgImageFetcher;
use App\Services\PageMeta\PageMetaFetcher;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PageMetaFetchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);
        Storage::fake(config('uigarage.publishing.public_disk'));
    }

    // The fake meta script answers with these tags; the fake image script
    // writes bytes where it was told to.
    private function fakeScripts(array $meta = []): void
    {
        Process::fake(function (PendingProcess $process) use ($meta) {
            $input = json_decode((string) $process->input, true);

            if (isset($input['out'])) {
                file_put_contents($input['out'], 'avif-bytes');

                return Process::result(json_encode(['ok' => true, 'width' => 1200, 'height' => 630]));
            }

            return Process::result(json_encode(['ok' => true, 'meta' => [
                'description' => 'Linear is a purpose-built tool for planning.',
                'og_title' => 'Linear',
                'og_description' => 'Plan and build products.',
                'og_image' => 'https://linear.app/og.png',
                'title' => 'Linear - Plan and build products',
                'h1' => 'Linear',
                ...$meta,
            ]]));
        });
    }

    // ──────────────────────────────────────────────
    // 1. OgImageFetcher
    // ──────────────────────────────────────────────
    public function test_the_og_image_is_stored_as_our_own_avif_copy(): void
    {
        $this->fakeScripts();
        $page = Page::factory()->create(['og_image_url' => 'https://linear.app/og.png']);

        $this->assertTrue(app(OgImageFetcher::class)->fetch($page));

        $path = "sites/{$page->website_id}/pages/{$page->id}/og.avif";
        Storage::disk(config('uigarage.publishing.public_disk'))->assertExists($path);
        $this->assertSame(['path' => $path, 'width' => 1200, 'height' => 630, 'source_url' => 'https://linear.app/og.png'], $page->fresh()?->og_image);
        $this->assertFalse(OgImageFetcher::needsFetch($page->fresh()));
    }

    public function test_an_unusable_image_stores_nothing(): void
    {
        Process::fake(['*' => Process::result(json_encode(['ok' => false, 'message' => 'Not an image']))]);
        $page = Page::factory()->create(['og_image_url' => 'https://linear.app/og.html']);

        $this->assertFalse(app(OgImageFetcher::class)->fetch($page));
        $this->assertNull($page->fresh()?->og_image);
    }

    public function test_the_copy_is_removed_when_the_site_dropped_its_image(): void
    {
        $disk = Storage::disk(config('uigarage.publishing.public_disk'));
        $disk->put('sites/1/pages/1/og.avif', 'old');
        $page = Page::factory()->create();
        $page->forceFill(['og_image' => ['path' => 'sites/1/pages/1/og.avif', 'width' => 1, 'height' => 1, 'source_url' => 'https://x.test/a.png']])->save();

        app(OgImageFetcher::class)->fetch($page);

        $disk->assertMissing('sites/1/pages/1/og.avif');
        $this->assertNull($page->fresh()?->og_image);
    }

    public function test_a_crashed_script_throws(): void
    {
        Process::fake(['*' => Process::result('', 'boom', 1)]);
        $page = Page::factory()->create(['og_image_url' => 'https://linear.app/og.png']);

        $this->expectException(PageMetaException::class);

        app(OgImageFetcher::class)->fetch($page);
    }

    // ──────────────────────────────────────────────
    // 2. PageMetaFetcher
    // ──────────────────────────────────────────────
    public function test_meta_is_stored_and_a_missing_type_is_guessed(): void
    {
        $this->fakeScripts();
        $page = Page::factory()->create(['path' => '/homepage', 'url' => 'https://linear.app/homepage', 'page_type_id' => null]);

        $this->assertTrue(app(PageMetaFetcher::class)->fetch($page));

        $page->refresh();
        $this->assertSame('Linear is a purpose-built tool for planning.', $page->meta_description);
        $this->assertSame('https://linear.app/og.png', $page->og_image_url);
        $this->assertSame(PageType::where('slug', 'home')->value('id'), $page->page_type_id);
        $this->assertNotNull($page->meta_checked_at);
    }

    public function test_an_editors_page_type_is_kept(): void
    {
        $this->fakeScripts();
        $about = PageType::where('slug', 'about')->value('id');
        $page = Page::factory()->create(['path' => '/', 'page_type_id' => $about]);

        app(PageMetaFetcher::class)->fetch($page);

        $this->assertSame($about, $page->refresh()->page_type_id);
    }

    // ──────────────────────────────────────────────
    // 3. Command
    // ──────────────────────────────────────────────
    public function test_the_command_reads_new_pages_and_copies_their_og_images(): void
    {
        // Arrange - one page to read, one already read, one failed capture
        $this->fakeScripts();
        $new = Page::factory()->status(PageStatus::InReview)->create();
        $read = Page::factory()->status(PageStatus::Published)->create(['meta_checked_at' => now()]);
        Page::factory()->status(PageStatus::Failed)->create();

        // Act
        $this->artisan('pages:fetch-meta')->assertSuccessful();

        // Assert
        $this->assertNotNull($new->fresh()?->og_image);
        $this->assertNull($read->fresh()?->og_image);
        Process::assertRanTimes(fn (PendingProcess $process) => str_contains((string) $process->input, '"out"'), 1);
    }
}
