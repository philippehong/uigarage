<?php

/**
 * CaptureFactory
 *
 * Test data for Capture: a desktop master 1440 CSS px wide at 2x.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a desktop capture 4,000 CSS px tall
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Capture>
 */
class CaptureFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'device' => Device::Desktop,
            'master_path' => 'sites/1/pages/1/captures/desktop/master.png',
            'width' => 2880,
            'height' => 8000,
            'css_width' => 1440,
            'density' => 2,
            'file_size' => 1_000_000,
            'browser_version' => '131.0.6778.33',
            'captured_at' => now(),
        ];
    }
}
