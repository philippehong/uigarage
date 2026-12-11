<?php

/**
 * SectionTypeFactory
 *
 * Test data for SectionType.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a valid row with a unique name and slug
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SectionType>
 */
class SectionTypeFactory extends Factory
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
            'section_type_group_id' => SectionTypeGroup::factory(),
            'position' => 0,
        ];
    }
}
