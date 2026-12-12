<?php

/**
 * SitemapTest
 *
 * Checks /sitemap.xml and /robots.txt (spec 006 T039): the sitemap lists
 * indexable public URLs only, and follows each page's noindex rule.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()                                    - lists count from 2 results
 * 2. test_it_lists_websites_pages_and_lists()
 * 3. test_it_leaves_out_pages_that_are_not_public()
 * 4. test_thin_lists_are_left_out()
 * 5. test_font_pages_need_three_websites_and_no_system_font()
 * 6. test_style_guides_follow_their_release_flag()
 * 7. test_robots_txt_names_the_sitemap()
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Features\StyleGuides;
use App\Models\Font;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Website;
use App\Models\WebsiteStyleGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    // A low threshold keeps the fixtures small: two public pages are
    // enough for a list to count as indexable here.
    protected function setUp(): void
    {
        parent::setUp();

        config(['uigarage.public.index_threshold' => 2]);
    }

    // ──────────────────────────────────────────────
    // 2. Websites, pages and lists
    // ──────────────────────────────────────────────
    public function test_it_lists_websites_pages_and_lists(): void
    {
        $type = PageType::factory()->create(['slug' => 'pricing']);
        $first = $this->publishedPage(['page_type_id' => $type->id]);
        $second = $this->publishedPage(['page_type_id' => $type->id]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));
        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);

        $locs = $this->locs((string) $response->getContent());
        foreach ([route('home'), route('pages.index'), route('sites.index'), route('pages.type', $type)] as $url) {
            $this->assertContains($url, $locs);
        }
        foreach ([$first, $second] as $page) {
            $this->assertContains(route('sites.show', $page->website), $locs);
            $this->assertContains(route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]), $locs);
        }
        $this->assertStringContainsString('<lastmod>', (string) $response->getContent());
    }

    // ──────────────────────────────────────────────
    // 3. Pages that are not public
    // ──────────────────────────────────────────────
    // A page in review, and a published page on a website that is not
    // published, both answer 404, so they must not be listed.
    public function test_it_leaves_out_pages_that_are_not_public(): void
    {
        $public = $this->publishedPage();
        $inReview = Page::factory()->inReview()->for($public->website)->create();
        $hiddenSite = Website::factory()->create(['published_at' => null]);
        $onHiddenSite = Page::factory()->published()->for($hiddenSite)->create();

        $locs = $this->locs((string) $this->get('/sitemap.xml')->getContent());

        $this->assertContains(route('sites.page', ['website' => $public->website->slug, 'page' => $public->slug]), $locs);
        $this->assertNotContains(route('sites.page', ['website' => $public->website->slug, 'page' => $inReview->slug]), $locs);
        $this->assertNotContains(route('sites.show', $hiddenSite), $locs);
        $this->assertNotContains(route('sites.page', ['website' => $hiddenSite->slug, 'page' => $onHiddenSite->slug]), $locs);
    }

    // ──────────────────────────────────────────────
    // 4. Thin lists
    // ──────────────────────────────────────────────
    // Lists under the threshold are noindex on the page itself.
    public function test_thin_lists_are_left_out(): void
    {
        $type = PageType::factory()->create(['slug' => 'careers']);
        $this->publishedPage(['page_type_id' => $type->id]);

        $locs = $this->locs((string) $this->get('/sitemap.xml')->getContent());

        $this->assertContains(route('home'), $locs);
        $this->assertNotContains(route('pages.index'), $locs);
        $this->assertNotContains(route('sites.index'), $locs);
        $this->assertNotContains(route('pages.type', $type), $locs);
    }

    // ──────────────────────────────────────────────
    // 5. Font pages
    // ──────────────────────────────────────────────
    // FontController marks a font page noindex under 3 websites, and
    // system fonts have no page at all.
    public function test_font_pages_need_three_websites_and_no_system_font(): void
    {
        $popular = Font::findOrMake('Inter', 'google');
        $rare = Font::findOrMake('Satoshi', 'fontshare');
        $system = Font::findOrMake('Arial');

        foreach (range(1, 3) as $index) {
            $page = $this->publishedPage();
            $page->fonts()->attach($popular, ['role' => 'heading', 'weights' => '[700]', 'uses' => 3]);
            $page->fonts()->attach($system, ['role' => 'body', 'weights' => '[400]', 'uses' => 3]);
            if ($index === 1) {
                $page->fonts()->attach($rare, ['role' => 'body', 'weights' => '[400]', 'uses' => 3]);
            }
        }

        $locs = $this->locs((string) $this->get('/sitemap.xml')->getContent());

        $this->assertContains(route('fonts.show', $popular), $locs);
        $this->assertNotContains(route('fonts.show', $rare), $locs);
        $this->assertNotContains(route('fonts.show', $system), $locs);
    }

    // ──────────────────────────────────────────────
    // 6. Style guides
    // ──────────────────────────────────────────────
    // While the style guide flag is staff-only, visitors get a 404 there.
    public function test_style_guides_follow_their_release_flag(): void
    {
        $page = $this->publishedPage();
        WebsiteStyleGuide::query()->create([
            'website_id' => $page->website_id, 'version' => 1, 'data' => [], 'raw_data' => [],
            'page_count' => 1, 'section_count' => 0, 'built_at' => now(),
        ]);
        $guideUrl = route('sites.style-guide', $page->website);

        $this->assertNotContains($guideUrl, $this->locs((string) $this->get('/sitemap.xml')->getContent()));

        Feature::for(null)->activate(StyleGuides::class);
        cache()->forget('sitemap.xml');

        $this->assertContains($guideUrl, $this->locs((string) $this->get('/sitemap.xml')->getContent()));
    }

    // ──────────────────────────────────────────────
    // 7. robots.txt
    // ──────────────────────────────────────────────
    public function test_robots_txt_names_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Sitemap: '.route('sitemap'), (string) $response->getContent());
        $this->assertStringContainsString("User-agent: *\nDisallow:", (string) $response->getContent());
    }

    // Every <loc> in the XML, decoded.
    /** @return list<string> */
    private function locs(string $xml): array
    {
        preg_match_all('#<loc>(.*?)</loc>#', $xml, $matches);

        return array_map(fn (string $loc) => html_entity_decode($loc), $matches[1]);
    }
}
