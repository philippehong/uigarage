<?php

/**
 * StyleSample
 *
 * Everything the style guide rules read, gathered once from a website's
 * visible desktop sections: text nodes, buttons, colour, radius, shadow
 * and spacing tallies, and the average palette share of each colour.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fields        - nodes, buttons, tallies, palette, counts
 * 2. addSection()  - walk one section's layout tree and palette
 * 3. visit()       - one tree node into the tallies
 * 4. tally()       - add uses (or a weight) to a value => uses map
 * 5. paletteShare()- average share of a colour across sections
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideBuilder - fills it
 * @see station/lib/structure.mjs - shape of the layout tree
 */

namespace App\Services\StyleGuides;

use App\Models\Section;
use App\Support\Colors\Color;

class StyleSample
{
    // ──────────────────────────────────────────────
    // 1. Fields
    // ──────────────────────────────────────────────
    /** @var list<TextNode> */
    public array $textNodes = [];

    /** @var list<TextNode> button leaves, their style keeps background, border, radius, padding */
    public array $buttons = [];

    /** @var array<string, int> hex => uses */
    public array $textColors = [];

    /** @var array<string, int> hex => area-weighted uses */
    public array $surfaces = [];

    /** @var array<string, int> */
    public array $borders = [];

    /** @var array<int, int> px => uses */
    public array $radii = [];

    /** @var array<string, int> css box-shadow => uses */
    public array $shadows = [];

    /** @var array<int, int> px => uses (gaps and paddings) */
    public array $spacing = [];

    /** @var array<string, float> hex => summed palette share */
    public array $palette = [];

    public int $sectionCount = 0;

    /** Sections captured with a layout tree (style data). Older ones have none. */
    public int $styledSectionCount = 0;

    /** @var array<int, true> pages with at least one styled section */
    public array $styledPageIds = [];

    /** @var array<int, true> */
    public array $pageIds = [];

    // ──────────────────────────────────────────────
    // 2. addSection()
    // ──────────────────────────────────────────────
    public function addSection(Section $section): void
    {
        $this->sectionCount++;
        $this->pageIds[$section->page_id] = true;

        foreach ($section->palette ?? [] as $entry) {
            $hex = strtoupper($entry['hex']);
            $this->palette[$hex] = ($this->palette[$hex] ?? 0) + $entry['share'];
        }

        $tree = $section->structured_data['layout']['tree'] ?? null;
        if (! is_array($tree)) {
            return;
        }
        $this->styledSectionCount++;
        $this->styledPageIds[$section->page_id] = true;

        foreach (TextNode::fromTree($tree, $section->id) as $node) {
            if ($node->type === 'button') {
                $this->buttons[] = $node;
            } else {
                $this->textNodes[] = $node;
            }
        }
        $this->visit($tree);
    }

    // ──────────────────────────────────────────────
    // 3. visit()
    // ──────────────────────────────────────────────
    // Boxes carry their surface on the node itself; text and buttons in
    // `style`. Both feed the same tallies.
    /** @param array<string, mixed> $node */
    private function visit(array $node): void
    {
        $style = is_array($node['style'] ?? null) ? $node['style'] : [];

        $this->tally($this->textColors, $style['color'] ?? null);

        // A page background matters more than a small card, so surfaces
        // count by area (one use per 100 x 100 px, at least one).
        $box = is_array($node['box'] ?? null) ? $node['box'] : [];
        $area = max(1, (int) round(((int) ($box['w'] ?? 0) * (int) ($box['h'] ?? 0)) / 10_000));

        foreach ([$node, $style] as $surface) {
            $this->tally($this->surfaces, $surface['background'] ?? null, $area);
            if (isset($surface['border']) && preg_match('/(#[0-9a-f]{6,8})/i', (string) $surface['border'], $match)) {
                $this->tally($this->borders, $match[1]);
            }
            if (is_numeric($surface['radius'] ?? null) && $surface['radius'] > 0) {
                $radius = (int) round((float) $surface['radius']);
                $this->radii[$radius] = ($this->radii[$radius] ?? 0) + 1;
            }
            if (isset($surface['shadow']) && is_string($surface['shadow']) && $surface['shadow'] !== '') {
                $this->shadows[$surface['shadow']] = ($this->shadows[$surface['shadow']] ?? 0) + 1;
            }
            foreach ((array) ($surface['padding'] ?? []) as $value) {
                $this->addSpace($value);
            }
        }
        $this->addSpace($node['layout']['gap'] ?? null);

        foreach ((array) ($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                $this->visit($child);
            }
        }
    }

    private function addSpace(mixed $value): void
    {
        if (is_numeric($value) && $value > 0 && $value <= 160) {
            $px = (int) round((float) $value);
            $this->spacing[$px] = ($this->spacing[$px] ?? 0) + 1;
        }
    }

    // ──────────────────────────────────────────────
    // 4. tally()
    // ──────────────────────────────────────────────
    /** @param array<string, int> $map */
    private function tally(array &$map, mixed $value, int $weight = 1): void
    {
        if (is_string($value) && $value !== '') {
            $key = strtoupper($value);
            $map[$key] = ($map[$key] ?? 0) + $weight;
        }
    }

    // ──────────────────────────────────────────────
    // 5. paletteShare()
    // ──────────────────────────────────────────────
    // A section's palette shares add up to about 1, so the average across
    // sections is the colour's share of the whole site. Near matches
    // count, because the palette is quantised and the tree is exact.
    /** @param array{0: int, 1: int, 2: int} $rgb */
    public function paletteShare(array $rgb): ?float
    {
        if ($this->sectionCount === 0) {
            return null;
        }
        $total = 0.0;
        $found = false;
        foreach ($this->palette as $hex => $share) {
            $parsed = Color::parse($hex);
            if ($parsed !== null && Color::distance($rgb, [$parsed[0], $parsed[1], $parsed[2]]) < 10) {
                $total += $share;
                $found = true;
            }
        }

        return $found ? round($total / $this->sectionCount, 3) : null;
    }
}
