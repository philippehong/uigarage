<?php

/**
 * StyleGuidesFlagTest
 *
 * The `style-guides` release flag and the Pro check (spec 006, FR-025,
 * FR-026): staff only, shared with React, enforced by middleware.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Flag answers      - staff on, member and visitor off
 * 2. Shared props      - active_flags and auth.is_pro
 * 3. Pro               - staff are Pro until billing ships
 * 4. FLAG_NAMES        - React list matches the PHP list
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Features;

use App\Features\StyleGuides;
use App\Models\User;
use App\Support\ReleaseFlags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StyleGuidesFlagTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. Flag answers
    // ──────────────────────────────────────────────
    public function test_the_flag_is_on_for_staff_only(): void
    {
        $this->assertTrue(ReleaseFlags::active(StyleGuides::NAME, User::factory()->admin()->create()));
        $this->assertTrue(ReleaseFlags::active(StyleGuides::NAME, User::factory()->editor()->create()));
        $this->assertFalse(ReleaseFlags::active(StyleGuides::NAME, User::factory()->create()));
        $this->assertFalse(ReleaseFlags::active(StyleGuides::NAME, null));
    }

    // ──────────────────────────────────────────────
    // 2. Shared props
    // ──────────────────────────────────────────────
    public function test_pages_share_the_flags_and_pro_state(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('active_flags', [])
            ->where('auth.is_pro', false));

        $this->actingAs(User::factory()->admin()->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('active_flags', ['style-guides', 'pro-billing', 'saves', 'mcp'])
                ->where('auth.is_pro', true));
    }

    // ──────────────────────────────────────────────
    // 3. Pro
    // ──────────────────────────────────────────────
    public function test_staff_are_pro_without_a_subscription(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->isPro());
        $this->assertTrue(User::factory()->editor()->create()->isPro());
        $this->assertFalse(User::factory()->create()->isPro());
    }

    // ──────────────────────────────────────────────
    // 4. FLAG_NAMES
    // ──────────────────────────────────────────────
    // A flag added on one side only would hide or show the wrong links.
    public function test_the_react_flag_list_matches_the_php_list(): void
    {
        $source = (string) file_get_contents(resource_path('js/lib/feature-flags.ts'));
        preg_match('/FLAG_NAMES = \[(.*?)\]/s', $source, $match);
        preg_match_all("/'([a-z0-9-]+)'/", $match[1] ?? '', $names);

        $this->assertSame(array_keys(ReleaseFlags::FLAGS), $names[1]);
    }
}
