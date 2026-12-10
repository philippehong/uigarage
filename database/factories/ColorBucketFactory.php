<?php

/**
 * ColorBucketFactory
 *
 * Test data for ColorBucket.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a valid row with a unique name and slug
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ColorBucket>
 */
class ColorBucketFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word());

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'kind' => ColorBucketKind::Hue,
            'swatch' => 'sw-blue',
            'position' => 0,
        ];
    }
}
