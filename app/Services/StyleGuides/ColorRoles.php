<?php

/**
 * ColorRoles
 *
 * Sorts a website's colours into the roles a designer names: brand,
 * text, surface, border and accent (research R5). Near-duplicates
 * (delta E under 3) merge, and every colour carries its hue bucket so
 * the page can link to "sites using this colour".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()     - the five roles
 * 2. brand()     - most used filled-button colour that is not neutral
 * 3. accents()   - other saturated colours with at least 2% share
 * 4. merge()     - hex => uses map -> merged, sorted colour list
 * 5. entry()     - one public colour value
 * ---------------------------------------------------------
 *
 * @see App\Support\Colors\Color - parsing, buckets, delta E
 * @see specs/006-site-style-guide/research.md R5
 */

namespace App\Services\StyleGuides;

use App\Support\Colors\Color;

class ColorRoles
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    /** @return array{brand: list<array<string, mixed>>, text: list<array<string, mixed>>, surface: list<array<string, mixed>>, border: list<array<string, mixed>>, accent: list<array<string, mixed>>} */
    public function build(StyleSample $sample): array
    {
        $brand = $this->brand($sample);
        $text = array_slice($this->merge($sample->textColors), 0, 3);
        $surface = array_slice($this->merge($sample->surfaces), 0, 4);
        $border = array_slice($this->merge($sample->borders), 0, 3);

        return [
            'brand' => array_map(fn (array $color) => $this->entry($color, $sample), $brand),
            'text' => array_map(fn (array $color) => $this->entry($color, $sample), $text),
            'surface' => array_map(fn (array $color) => $this->entry($color, $sample), $surface),
            'border' => array_map(fn (array $color) => $this->entry($color, $sample), $border),
            'accent' => array_map(fn (array $color) => $this->entry($color, $sample), $this->accents($sample, $brand)),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. brand()
    // ──────────────────────────────────────────────
    // Buttons show the brand colour more reliably than anything else on a
    // page. With no coloured button, the most used saturated surface or
    // text colour stands in.
    /** @return list<array{rgb: array{0: int, 1: int, 2: int}, uses: int}> */
    private function brand(StyleSample $sample): array
    {
        $buttonColors = [];
        foreach ($sample->buttons as $button) {
            $background = $button->style['background'] ?? null;
            if (is_string($background) && $background !== '') {
                $key = strtoupper($background);
                $buttonColors[$key] = ($buttonColors[$key] ?? 0) + 1;
            }
        }

        foreach ([$buttonColors, $sample->surfaces + $sample->textColors] as $source) {
            $saturated = array_values(array_filter($this->merge($source), fn (array $color) => $this->isColourful($color['rgb'])));
            if ($saturated !== []) {
                return [$saturated[0]];
            }
        }

        return [];
    }

    // ──────────────────────────────────────────────
    // 3. accents()
    // ──────────────────────────────────────────────
    /**
     * @param  list<array{rgb: array{0: int, 1: int, 2: int}, uses: int}>  $brand
     * @return list<array{rgb: array{0: int, 1: int, 2: int}, uses: int}>
     */
    private function accents(StyleSample $sample, array $brand): array
    {
        $all = [];
        foreach ([$sample->surfaces, $sample->textColors, $sample->borders] as $source) {
            foreach ($source as $hex => $uses) {
                $all[$hex] = ($all[$hex] ?? 0) + $uses;
            }
        }

        $accents = [];
        foreach ($this->merge($all) as $color) {
            if (! $this->isColourful($color['rgb'])) {
                continue;
            }
            if ($brand !== [] && Color::distance($color['rgb'], $brand[0]['rgb']) < 10) {
                continue;
            }
            if (($sample->paletteShare($color['rgb']) ?? 0) < 0.02 && $color['uses'] < 3) {
                continue;
            }
            $accents[] = $color;
        }

        return array_slice($accents, 0, 4);
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    private function isColourful(array $rgb): bool
    {
        return ! in_array(Color::bucket($rgb), ['white', 'black', 'gray'], true);
    }

    // ──────────────────────────────────────────────
    // 4. merge()
    // ──────────────────────────────────────────────
    // See-through colours (alpha under 50%) are overlays, not palette
    // colours, so they are left out. The heavier of two near-duplicates
    // keeps its value and takes the other's uses.
    /**
     * @param  array<string, int>  $uses
     * @return list<array{rgb: array{0: int, 1: int, 2: int}, uses: int}>
     */
    public function merge(array $uses): array
    {
        arsort($uses);
        $merged = [];
        foreach ($uses as $hex => $count) {
            $parsed = Color::parse((string) $hex);
            if ($parsed === null || $parsed[3] < 0.5) {
                continue;
            }
            $rgb = [$parsed[0], $parsed[1], $parsed[2]];
            foreach ($merged as $index => $color) {
                if (Color::distance($rgb, $color['rgb']) < 3) {
                    $merged[$index]['uses'] += $count;

                    continue 2;
                }
            }
            $merged[] = ['rgb' => $rgb, 'uses' => $count];
        }
        usort($merged, fn (array $a, array $b) => $b['uses'] <=> $a['uses']);

        return $merged;
    }

    // ──────────────────────────────────────────────
    // 5. entry()
    // ──────────────────────────────────────────────
    /**
     * @param  array{rgb: array{0: int, 1: int, 2: int}, uses: int}  $color
     * @return array{hex: string, share: float|null, uses: int, bucket: string}
     */
    private function entry(array $color, StyleSample $sample): array
    {
        return [
            'hex' => Color::hex($color['rgb']),
            'share' => $sample->paletteShare($color['rgb']),
            'uses' => $color['uses'],
            'bucket' => Color::bucket($color['rgb']),
        ];
    }
}
