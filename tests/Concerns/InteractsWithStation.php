<?php

/**
 * InteractsWithStation
 *
 * Test helpers for the station API: a signed-in station, a claimed
 * website with a page and a desktop master, and a valid result body.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. stationHeaders()      - a fresh station and its bearer header
 * 2. claimedPage()         - website claimed by the station, page, capture
 * 3. validResult()         - a result body that passes validation
 * ---------------------------------------------------------
 */

namespace Tests\Concerns;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Station;
use App\Models\Website;

trait InteractsWithStation
{
    protected Station $station;

    // ──────────────────────────────────────────────
    // 1. stationHeaders()
    // ──────────────────────────────────────────────
    /** @return array<string, string> */
    protected function stationHeaders(): array
    {
        [$this->station, $token] = Station::issueToken('Test Mac mini');

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    // ──────────────────────────────────────────────
    // 2. claimedPage()
    // ──────────────────────────────────────────────
    // A desktop master 1440 x 4000 CSS px (2880 x 8000 device px).
    protected function claimedPage(PageStatus $status = PageStatus::Capturing): Page
    {
        $website = Website::factory()->create(['domain' => 'linear.app', 'slug' => 'linear', 'name' => 'Linear']);
        $website->status = WebsiteStatus::Capturing;
        $website->claimed_by_station_id = $this->station->id;
        $website->claimed_at = now();
        $website->save();

        $page = Page::factory()->for($website)->status($status)->create([
            'url' => 'https://linear.app/pricing',
            'path' => '/pricing',
            'slug' => 'pricing',
        ]);

        Capture::factory()->for($page)->create(['device' => Device::Desktop]);

        return $page;
    }

    // ──────────────────────────────────────────────
    // 3. validResult()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    protected function validResult(): array
    {
        return [
            'title' => 'Pricing | Linear',
            'page_type' => 'pricing',
            'tagger' => ['driver' => 'claude-cli', 'model' => 'sonnet-5.5', 'prompt_version' => 'v1'],
            'sections' => [
                [
                    'position' => 1,
                    'section_type' => 'navbar',
                    'title' => 'Main navigation',
                    'landmark' => 'header',
                    'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 72]],
                    'styles' => ['minimal'],
                    'keywords' => ['sticky header'],
                    'colors' => ['background' => 'black', 'accent' => 'purple', 'tones' => ['dark']],
                ],
                [
                    'position' => 2,
                    'section_type' => 'pricing-table',
                    'title' => 'Plans',
                    'description' => 'Three plans with a monthly and yearly switch.',
                    'boxes' => ['desktop' => ['x' => 0, 'y' => 72, 'width' => 1440, 'height' => 900]],
                    'styles' => ['minimal', 'bold'],
                    'keywords' => ['monthly yearly toggle', 'glowing card border'],
                    'palette' => [['hex' => '#08090a', 'share' => 0.8], ['hex' => '#5e6ad2', 'share' => 0.2]],
                    'colors' => ['background' => 'black', 'tones' => ['dark']],
                    'uncertain_fields' => ['styles'],
                    'structured_data' => ['copy' => ['headline' => 'Pricing']],
                ],
                [
                    'position' => 3,
                    'section_type' => 'pricing-table',
                    'title' => 'Enterprise',
                    'landmark' => 'footer',
                    'boxes' => ['desktop' => ['x' => 0, 'y' => 972, 'width' => 1440, 'height' => 600]],
                ],
            ],
        ];
    }
}
