<?php

/**
 * SectionFactory
 *
 * Test data for Section.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a hidden-free section with a desktop box
 * 2. States       - published() with fake public image paths
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Section>
 */
class SectionFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        return [
            'page_id' => Page::factory(),
            'position' => fake()->unique()->numberBetween(1, 1_000_000),
            'slug' => fake()->unique()->lexify('section-????'),
            'section_type_id' => SectionType::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(12),
            'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 800]],
            'palette' => [['hex' => '#0a2540', 'share' => 0.6], ['hex' => '#ffffff', 'share' => 0.4]],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. States
    // ──────────────────────────────────────────────
    public function published(): static
    {
        return $this->afterMaking(function (Section $section) {
            $section->published_at = now();
            $section->images = ['desktop' => [
                'thumb' => "sections/{$section->slug}/desktop-thumb.avif",
                'large' => "sections/{$section->slug}/desktop-large.avif",
            ]];
        });
    }
}
