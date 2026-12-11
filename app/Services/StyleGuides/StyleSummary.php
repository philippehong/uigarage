<?php

/**
 * StyleSummary
 *
 * One plain sentence about a website's look, built from the guide's own
 * values with fixed templates (no AI, never empty).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()        - name + fonts + surface + brand colour + buttons
 * 2. fontPart()     - "Inter for headings and body text"
 * 3. surfacePart()  - "on a white surface" / "on a dark surface"
 * 4. buttonPart()   - "pill buttons" / "rounded buttons" / "square buttons"
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideBuilder - the caller
 */

namespace App\Services\StyleGuides;

use App\Support\Colors\Color;

class StyleSummary
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    /**
     * @param  list<array<string, mixed>>  $typeScale
     * @param  array<string, list<array<string, mixed>>>  $colors
     * @param  list<array<string, mixed>>  $buttons
     */
    public function build(string $name, array $typeScale, array $colors, array $buttons): string
    {
        $sentence = $name.' uses '.$this->fontPart($typeScale);

        $surface = $this->surfacePart($colors['surface'][0]['hex'] ?? null);
        if ($surface !== null) {
            $sentence .= ' '.$surface;
        }

        $extras = [];
        if (isset($colors['brand'][0])) {
            $extras[] = 'a '.$colors['brand'][0]['bucket'].' brand colour ('.$colors['brand'][0]['hex'].')';
        }
        $buttonPart = $this->buttonPart($buttons);
        if ($buttonPart !== null) {
            $extras[] = $buttonPart;
        }
        if ($extras !== []) {
            $sentence .= ', with '.implode(' and ', $extras);
        }

        return $sentence.'.';
    }

    // ──────────────────────────────────────────────
    // 2. fontPart()
    // ──────────────────────────────────────────────
    /** @param list<array<string, mixed>> $typeScale */
    private function fontPart(array $typeScale): string
    {
        $byRole = [];
        foreach ($typeScale as $role) {
            $byRole[$role['role']] = $role['font'];
        }
        $heading = $byRole['h1'] ?? $byRole['display'] ?? $byRole['h2'] ?? null;
        $body = $byRole['body'] ?? null;

        return match (true) {
            $heading === null && $body === null => 'its own type',
            $heading === null => "{$body} for body text",
            $body === null => "{$heading} for headings",
            $heading === $body => "{$heading} for headings and body text",
            default => "{$heading} for headings and {$body} for body text",
        };
    }

    // ──────────────────────────────────────────────
    // 3. surfacePart()
    // ──────────────────────────────────────────────
    private function surfacePart(?string $hex): ?string
    {
        $parsed = Color::parse($hex);
        if ($parsed === null) {
            return null;
        }
        $bucket = Color::bucket([$parsed[0], $parsed[1], $parsed[2]]);

        return match ($bucket) {
            'white' => 'on a white surface',
            'black' => 'on a dark surface',
            'gray' => Color::lightness([$parsed[0], $parsed[1], $parsed[2]]) < 0.5 ? 'on a dark surface' : 'on a light gray surface',
            default => "on a {$bucket} surface",
        };
    }

    // ──────────────────────────────────────────────
    // 4. buttonPart()
    // ──────────────────────────────────────────────
    /** @param list<array<string, mixed>> $buttons */
    private function buttonPart(array $buttons): ?string
    {
        if ($buttons === []) {
            return null;
        }
        $radius = (int) $buttons[0]['radius'];

        return match (true) {
            $radius >= SpacingScale::PILL => 'pill buttons',
            $radius >= 4 => 'rounded buttons',
            default => 'square buttons',
        };
    }
}
