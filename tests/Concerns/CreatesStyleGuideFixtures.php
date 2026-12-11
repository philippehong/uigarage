<?php

/**
 * CreatesStyleGuideFixtures
 *
 * Layout trees and published sections shaped like the station's output,
 * for the style guide tests (spec 006).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. heroTree()            - h1, body text, eyebrow, two buttons, surfaces
 * 2. featuresTree()        - h2s, more body text, a card grid with gaps
 * 3. styledSection()       - a published section with a tree
 * 4. websiteWithGuideData()- a published website with two styled sections
 * ---------------------------------------------------------
 *
 * @see station/lib/structure.mjs - the real tree shape
 */

namespace Tests\Concerns;

use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\Website;

trait CreatesStyleGuideFixtures
{
    use CreatesPublicPages;

    // ──────────────────────────────────────────────
    // 1. heroTree()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    protected function heroTree(): array
    {
        $text = fn (string $type, string $text, int $size, int $weight, string $color, array $box, array $extra = []) => [
            'type' => $type,
            'text' => $text,
            'box' => $box,
            'style' => ['font' => 'Inter', 'size' => $size, 'weight' => $weight, 'lineHeight' => (int) round($size * 1.2), 'tracking' => 0, 'color' => $color, ...$extra],
        ];

        return [
            'type' => 'box',
            'box' => ['x' => 0, 'y' => 0, 'w' => 1200, 'h' => 700],
            'background' => '#FFFFFF',
            'padding' => [64, 32, 64, 32],
            'layout' => ['display' => 'flex', 'gap' => 24],
            'children' => [
                $text('text', 'NEW FOR TEAMS', 12, 600, '#635BFF', ['x' => 100, 'y' => 60, 'w' => 140, 'h' => 16], ['transform' => 'uppercase', 'tracking' => 1.2]),
                $text('heading', 'Financial infrastructure for the internet', 56, 600, '#0A2540', ['x' => 100, 'y' => 100, 'w' => 800, 'h' => 140], ['tracking' => -1.12]) + ['level' => 1],
                $text('text', 'Millions of companies of all sizes use our software to accept payments and grow revenue.', 18, 400, '#425466', ['x' => 100, 'y' => 260, 'w' => 600, 'h' => 60]),
                [
                    'type' => 'button', 'text' => 'Start now', 'box' => ['x' => 100, 'y' => 360, 'w' => 120, 'h' => 40],
                    'style' => ['font' => 'Inter', 'size' => 15, 'weight' => 500, 'lineHeight' => 20, 'tracking' => 0, 'color' => '#FFFFFF', 'background' => '#635BFF', 'radius' => 9999, 'padding' => [10, 18, 10, 18]],
                ],
                [
                    'type' => 'button', 'text' => 'Contact sales', 'box' => ['x' => 240, 'y' => 360, 'w' => 140, 'h' => 40],
                    'style' => ['font' => 'Inter', 'size' => 15, 'weight' => 500, 'lineHeight' => 20, 'tracking' => 0, 'color' => '#0A2540', 'border' => '1px #E3E8EE', 'radius' => 9999, 'padding' => [10, 18, 10, 18]],
                ],
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. featuresTree()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    protected function featuresTree(): array
    {
        $card = fn (int $x, string $title) => [
            'type' => 'box',
            'box' => ['x' => $x, 'y' => 120, 'w' => 360, 'h' => 240],
            'background' => '#F6F9FC',
            'radius' => 8,
            'shadow' => '0 2px 5px #3C425714',
            'padding' => [24, 24, 24, 24],
            'children' => [
                ['type' => 'heading', 'level' => 3, 'text' => $title, 'box' => ['x' => $x + 24, 'y' => 144, 'w' => 300, 'h' => 28],
                    'style' => ['font' => 'Inter', 'size' => 20, 'weight' => 600, 'lineHeight' => 28, 'tracking' => 0, 'color' => '#0A2540']],
                ['type' => 'text', 'text' => 'Accept payments online, in person and around the world with one integration.', 'box' => ['x' => $x + 24, 'y' => 180, 'w' => 300, 'h' => 48],
                    'style' => ['font' => 'Inter', 'size' => 18, 'weight' => 400, 'lineHeight' => 28, 'tracking' => 0, 'color' => '#425466']],
            ],
        ];

        return [
            'type' => 'box',
            'box' => ['x' => 0, 'y' => 0, 'w' => 1200, 'h' => 500],
            'background' => '#FFFFFF',
            'layout' => ['display' => 'grid', 'gap' => 32],
            'padding' => [48, 0, 48, 0],
            'children' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'A fully integrated suite', 'box' => ['x' => 0, 'y' => 40, 'w' => 700, 'h' => 48],
                    'style' => ['font' => 'Inter', 'size' => 38, 'weight' => 600, 'lineHeight' => 48, 'tracking' => -0.5, 'color' => '#0A2540']],
                $card(0, 'Payments'),
                $card(400, 'Billing'),
                $card(800, 'Connect'),
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 3. styledSection()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $attributes
     */
    protected function styledSection(Page $page, array $tree, int $top, array $attributes = []): Section
    {
        return $this->publishedSection($page, [
            'boxes' => ['desktop' => ['x' => 0, 'y' => $top, 'width' => 1440, 'height' => $tree['box']['h']]],
            'palette' => [['hex' => '#FFFFFF', 'share' => 0.7], ['hex' => '#635BFF', 'share' => 0.08], ['hex' => '#0A2540', 'share' => 0.22]],
            'structured_data' => ['layout' => ['size' => ['width' => 1200, 'height' => $tree['box']['h']], 'tree' => $tree]],
            ...$attributes,
        ]);
    }

    // ──────────────────────────────────────────────
    // 4. websiteWithGuideData()
    // ──────────────────────────────────────────────
    protected function websiteWithGuideData(): Website
    {
        $page = $this->publishedPage();
        Capture::factory()->for($page)->create();
        $this->styledSection($page, $this->heroTree(), 0, ['position' => 1]);
        $this->styledSection($page, $this->featuresTree(), 700, ['position' => 2]);

        return $page->website;
    }
}
