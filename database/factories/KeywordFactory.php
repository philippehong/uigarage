<?php

/**
 * KeywordFactory
 *
 * Test data for Keyword.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a valid row with a unique name and slug
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Enums\KeywordStatus;
use App\Models\Keyword;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Keyword>
 */
class KeywordFactory extends Factory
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
            'status' => KeywordStatus::Approved,
        ];
    }
}
