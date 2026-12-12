<?php

/**
 * SeoFoundationsTest
 *
 * Spec 011, US4: industry and style landing pages, page images for rich
 * results, sitemap landing entries, and IndexNow pings with a cleared
 * sitemap cache when a page goes live or leaves.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Landing pages   - list, 404 when empty, noindex rules, canonical
 * 2. Page images     - seo.images on the page view
 * 3. Sitemap         - landing pages from 3 pages
 * 4. IndexNow        - ping payload, failure, key file, publish hook
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Exceptions\IndexNowException;
use App\Jobs\PingIndexNowJob;
use App\Models\Industry;
use App\Models\Style;
use App\Models\Website;
use App\Services\PublicSite\PublicUrlsChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SeoFoundationsTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Landing pages
    // ──────────────────────────────────────────────
    public function test_an_industry_landing_page_lists_its_pages_and_is_indexable_from_three(): void
    {
        // Arrange - a parent industry matches its child-tagged websites
        $finance = Industry::factory()->create(['name' => 'Finance', 'slug' => 'finance', 'parent_id' => null]);
        $payments = Industry::factory()->create(['slug' => 'finance-payments', 'parent_id' => $finance->id]);
        foreach (range(1, 3) as $i) {
            $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $payments->id]));
        }
        $this->publishedPage();

        // Act + Assert
        $this->get('/industries/finance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pages/index')
                ->where('pages.total', 3)
                ->where('seo.title', 'Finance website design examples')
                ->where('seo.heading', 'Finance website design examples')
                ->where('seo.noindex', false)
                ->where('seo.canonical', route('industries.show', ['industry' => 'finance'])));
    }

    public function test_a_thin_or_filtered_landing_page_is_noindex(): void
    {
        // Arrange
        $minimal = Style::factory()->create(['name' => 'Minimal', 'slug' => 'minimal']);
        $this->publishedPage()->website->styles()->attach($minimal);

        // Act + Assert - one page is below the threshold of 3
        $this->get('/styles/minimal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('seo.noindex', true));

        foreach (range(1, 2) as $i) {
            $this->publishedPage()->website->styles()->attach($minimal);
        }
        $this->get('/styles/minimal')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', false));
        $this->get('/styles/minimal?color=nothing')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', true));
    }

    public function test_an_empty_or_unknown_landing_page_is_a_404(): void
    {
        Industry::factory()->create(['slug' => 'empty']);
        Style::factory()->create(['slug' => 'unused']);

        $this->get('/industries/empty')->assertNotFound();
        $this->get('/styles/unused')->assertNotFound();
        $this->get('/industries/nothing-here')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 2. Page images
    // ──────────────────────────────────────────────
    // Google Images and the JSON-LD on the page read these captions.
    public function test_the_page_view_lists_section_images_with_captions(): void
    {
        $website = Website::factory()->published()->create(['name' => 'Stripe']);
        $page = $this->publishedPage(website: $website);
        $this->publishedSection($page, ['title' => 'Pricing table']);

        $this->get(route('sites.page', ['website' => $website->slug, 'page' => $page->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('seo.images.0.caption', 'Pricing table section from Stripe'));
    }

    // ──────────────────────────────────────────────
    // 3. Sitemap
    // ──────────────────────────────────────────────
    public function test_the_sitemap_lists_landing_pages_with_three_pages(): void
    {
        $fintech = Industry::factory()->create(['slug' => 'fintech']);
        $thin = Industry::factory()->create(['slug' => 'thin']);
        foreach (range(1, 3) as $i) {
            $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $fintech->id]));
        }
        $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $thin->id]));

        $xml = (string) $this->get('/sitemap.xml')->getContent();

        $this->assertStringContainsString('<loc>'.route('industries.show', ['industry' => 'fintech']).'</loc>', $xml);
        $this->assertStringNotContainsString(route('industries.show', ['industry' => 'thin']), $xml);
    }

    // ──────────────────────────────────────────────
    // 4. IndexNow
    // ──────────────────────────────────────────────
    public function test_the_ping_sends_every_url_with_the_key(): void
    {
        config(['uigarage.indexnow.key' => 'abc12345key', 'app.url' => 'https://uigarage.net']);
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);

        (new PingIndexNowJob(['https://uigarage.net/sites/stripe/pricing']))->handle();

        Http::assertSent(fn ($request) => $request['host'] === 'uigarage.net'
            && $request['key'] === 'abc12345key'
            && $request['urlList'] === ['https://uigarage.net/sites/stripe/pricing']
            && str_ends_with((string) $request['keyLocation'], '/indexnow-key.txt'));
    }

    public function test_a_refused_ping_throws_so_the_job_retries(): void
    {
        config(['uigarage.indexnow.key' => 'abc12345key']);
        Http::fake(['api.indexnow.org/*' => Http::response('', 403)]);

        $this->expectException(IndexNowException::class);

        (new PingIndexNowJob(['https://example.test/a']))->handle();
    }

    public function test_the_key_file_is_served_only_when_a_key_is_set(): void
    {
        $this->get('/indexnow-key.txt')->assertNotFound();

        config(['uigarage.indexnow.key' => 'abc12345key']);
        $this->get('/indexnow-key.txt')->assertOk()->assertSeeText('abc12345key');
    }

    public function test_a_changed_page_clears_the_sitemap_and_queues_a_ping_when_on(): void
    {
        Bus::fake([PingIndexNowJob::class]);
        $page = $this->publishedPage();
        Cache::put('sitemap.xml', 'old', 3600);

        // Off by default: only the cache is cleared.
        app(PublicUrlsChanged::class)->forPage($page);
        $this->assertNull(Cache::get('sitemap.xml'));
        Bus::assertNotDispatched(PingIndexNowJob::class);

        config(['uigarage.indexnow.key' => 'abc12345key']);
        app(PublicUrlsChanged::class)->forPage($page);
        Bus::assertDispatched(PingIndexNowJob::class, fn (PingIndexNowJob $job) => in_array(route('sites.show', $page->website), $job->urls, true));
    }
}
