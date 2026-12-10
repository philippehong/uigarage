<?php

/**
 * WebsiteFactory
 *
 * Test data for Website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a queued website with a unique domain and slug
 * 2. States       - capturing(), published()
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Enums\WebsiteStatus;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Website>
 */
class WebsiteFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        $word = fake()->unique()->lexify('??????');

        return [
            'name' => Str::title($word),
            'slug' => $word,
            'domain' => $word.'.com',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. States
    // ──────────────────────────────────────────────
    // Status is not fillable, so states use afterMaking to set it directly.
    public function capturing(): static
    {
        return $this->afterMaking(function (Website $website) {
            $website->status = WebsiteStatus::Capturing;
            $website->claimed_at = now();
        });
    }

    public function published(): static
    {
        return $this->afterMaking(function (Website $website) {
            $website->status = WebsiteStatus::Published;
            $website->published_at = now();
        });
    }
}
