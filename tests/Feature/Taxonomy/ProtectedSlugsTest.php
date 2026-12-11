<?php

/**
 * ProtectedSlugsTest
 *
 * Keeps ProtectedSlugs in step with the code that sends slugs: the
 * station's section and page type guesses and the server's
 * PageTypeGuesser. If someone adds a slug there, this fails until it is
 * protected too, so the admin cannot delete a value the station needs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. slugsIn()       - read quoted slugs out of a source file
 * 2. Section types   - station/lib/sections.mjs
 * 3. Page types      - station/lib/urls.mjs and PageTypeGuesser
 * 4. Seeded          - every protected slug exists after seeding
 * ---------------------------------------------------------
 *
 * @see App\Support\Taxonomy\ProtectedSlugs
 */

namespace Tests\Feature\Taxonomy;

use App\Models\PageType;
use App\Models\SectionType;
use App\Support\Taxonomy\ProtectedSlugs;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProtectedSlugsTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. slugsIn()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    private function slugsIn(string $path, string $pattern): array
    {
        preg_match_all($pattern, (string) file_get_contents(base_path($path)), $matches);

        return array_values(array_unique($matches[1]));
    }

    // ──────────────────────────────────────────────
    // 2. Section types
    // ──────────────────────────────────────────────
    public function test_every_section_type_the_station_guesses_is_protected(): void
    {
        // Arrange - "type: 'hero'" in guessType()
        $sent = $this->slugsIn('station/lib/sections.mjs', "/type: '([a-z0-9-]+)'/");

        // Assert
        $this->assertNotEmpty($sent);
        $this->assertSame([], array_values(array_diff($sent, ProtectedSlugs::SECTION_TYPES)));
    }

    // ──────────────────────────────────────────────
    // 3. Page types
    // ──────────────────────────────────────────────
    public function test_every_page_type_the_station_or_guesser_sends_is_protected(): void
    {
        // Arrange - "/^\/pricing$/, 'pricing']" in urls.mjs and
        // "=> 'pricing'" in PageTypeGuesser
        $station = $this->slugsIn('station/lib/urls.mjs', "/, '([a-z0-9-]+)'\\]/");
        $server = $this->slugsIn('app/Support/PageTypeGuesser.php', "/=> '([a-z0-9-]+)'/");

        // Assert
        $this->assertNotEmpty($station);
        $this->assertNotEmpty($server);
        $this->assertSame([], array_values(array_diff([...$station, ...$server], ProtectedSlugs::PAGE_TYPES)));
    }

    // ──────────────────────────────────────────────
    // 4. Seeded
    // ──────────────────────────────────────────────
    public function test_every_protected_slug_exists_after_seeding(): void
    {
        // Act
        $this->seed(TaxonomySeeder::class);

        // Assert
        $this->assertSame([], array_values(array_diff(ProtectedSlugs::SECTION_TYPES, SectionType::query()->pluck('slug')->all())));
        $this->assertSame([], array_values(array_diff(ProtectedSlugs::PAGE_TYPES, PageType::query()->pluck('slug')->all())));
    }
}
