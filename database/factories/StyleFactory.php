<?php

/**
 * StyleFactory
 *
 * Test data for Style.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a valid row with a unique name and slug
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Models\Style;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Style>
 */
class StyleFactory extends Factory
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
            'position' => 0,
        ];
    }
}
