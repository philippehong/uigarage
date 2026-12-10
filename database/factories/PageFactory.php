<?php

/**
 * PageFactory
 *
 * Test data for Page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a queued page on a new website
 * 2. States       - status(), inReview(), approved(), published()
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        $slug = fake()->unique()->lexify('page-????');

        return [
            'website_id' => Website::factory(),
            'url' => 'https://example.com/'.$slug,
            'path' => '/'.$slug,
            'slug' => $slug,
            'title' => fake()->sentence(3),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. States
    // ──────────────────────────────────────────────
    public function status(PageStatus $status): static
    {
        return $this->afterMaking(function (Page $page) use ($status) {
            $page->status = $status;

            if ($status === PageStatus::InReview) {
                $page->submitted_at = now();
            }

            if ($status === PageStatus::Published) {
                $page->published_at = now();
            }
        });
    }

    public function inReview(): static
    {
        return $this->status(PageStatus::InReview);
    }

    public function approved(): static
    {
        return $this->status(PageStatus::Approved);
    }

    public function published(): static
    {
        return $this->status(PageStatus::Published);
    }
}
