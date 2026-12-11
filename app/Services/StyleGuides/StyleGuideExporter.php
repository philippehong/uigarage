<?php

/**
 * StyleGuideExporter
 *
 * Turns a stored style guide into the four Pro downloads (research R10):
 * DESIGN.md for agents, a Tailwind 4 @theme block, plain CSS variables
 * and W3C design tokens JSON. All four use the same token names.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FORMATS      - format => filename and content type
 * 2. tokens()     - guide -> flat token list (name, type, value)
 * 3. designMd()   - Markdown with our own DESIGN.md headings
 * 4. tailwind()   - @theme { ... }
 * 5. css()        - :root { ... }
 * 6. json()       - DTCG tokens ($value, $type) grouped by kind
 * 7. Helpers      - font stack, colour names
 * 8. forSection() - one section's values as tokens (Style card, US4)
 *    sectionCss(), sectionTailwind() - the card's two copy formats
 * ---------------------------------------------------------
 *
 * @see specs/006-site-style-guide/research.md R10
 * @see App\Http\Controllers\PublicSite\StyleGuideDownloadController
 */

namespace App\Services\StyleGuides;

use Illuminate\Support\Str;
use InvalidArgumentException;

class StyleGuideExporter
{
    // ──────────────────────────────────────────────
    // 1. FORMATS
    // ──────────────────────────────────────────────
    public const FORMATS = [
        'design-md' => ['file' => 'DESIGN.md', 'type' => 'text/markdown; charset=UTF-8'],
        'tailwind' => ['file' => 'tailwind.css', 'type' => 'text/css; charset=UTF-8'],
        'css' => ['file' => 'variables.css', 'type' => 'text/css; charset=UTF-8'],
        'json' => ['file' => 'tokens.json', 'type' => 'application/json'],
    ];

    /** @param array<string, mixed> $guide */
    public function export(string $format, array $guide): string
    {
        return match ($format) {
            'design-md' => $this->designMd($guide),
            'tailwind' => $this->tailwind($guide),
            'css' => $this->css($guide),
            'json' => $this->json($guide),
            default => throw new InvalidArgumentException("Unknown style guide format \"{$format}\"."),
        };
    }

    /** @param array<string, mixed> $guide */
    public function filename(string $format, array $guide): string
    {
        return Str::slug((string) ($guide['website']['name'] ?? 'site')).'-'.self::FORMATS[$format]['file'];
    }

    // ──────────────────────────────────────────────
    // 2. tokens()
    // ──────────────────────────────────────────────
    // One list drives the three CSS-like formats, so they never disagree.
    /**
     * @param  array<string, mixed>  $guide
     * @return list<array{group: string, name: string, type: string, value: string|int|float}>
     */
    public function tokens(array $guide): array
    {
        $tokens = [];

        // Fonts: one per family role (heading, body, code).
        $fontRoles = [];
        foreach ((array) ($guide['fonts'] ?? []) as $font) {
            foreach ((array) $font['roles'] as $role) {
                if (in_array($role, ['heading', 'body', 'code'], true) && ! isset($fontRoles[$role])) {
                    $fontRoles[$role] = $font['name'];
                }
            }
        }
        foreach ((array) ($guide['type_scale'] ?? []) as $role) {
            $kind = in_array($role['role'], ['display', 'h1', 'h2', 'h3'], true) ? 'heading' : 'body';
            $fontRoles[$kind] ??= $role['font'];
        }
        foreach ($fontRoles as $role => $name) {
            $tokens[] = ['group' => 'font', 'name' => "font-{$role}", 'type' => 'fontFamily', 'value' => $this->fontStack($name, $role)];
        }

        // Type scale: size plus its line height, spacing and weight.
        foreach ((array) ($guide['type_scale'] ?? []) as $role) {
            $name = "text-{$role['role']}";
            $tokens[] = ['group' => 'text', 'name' => $name, 'type' => 'dimension', 'value' => $this->rem((int) $role['size'])];
            if ($role['line_height'] !== null) {
                $tokens[] = ['group' => 'text', 'name' => "{$name}--line-height", 'type' => 'number', 'value' => $role['line_height']];
            }
            if ((float) $role['letter_spacing'] !== 0.0) {
                $tokens[] = ['group' => 'text', 'name' => "{$name}--letter-spacing", 'type' => 'dimension', 'value' => $role['letter_spacing'].'em'];
            }
            $tokens[] = ['group' => 'text', 'name' => "{$name}--font-weight", 'type' => 'fontWeight', 'value' => (int) $role['weight']];
        }

        // Colours: brand, brand-2, text, text-2...
        foreach ((array) ($guide['colors'] ?? []) as $role => $colors) {
            foreach (array_values((array) $colors) as $index => $color) {
                $suffix = $index === 0 ? '' : '-'.($index + 1);
                $tokens[] = ['group' => 'color', 'name' => "color-{$role}{$suffix}", 'type' => 'color', 'value' => $color['hex']];
            }
        }

        if (isset($guide['spacing']['base'])) {
            $tokens[] = ['group' => 'spacing', 'name' => 'spacing', 'type' => 'dimension', 'value' => $this->rem((int) $guide['spacing']['base'])];
        }

        // Radius: smallest first, the pill last.
        $radii = (array) ($guide['radius'] ?? []);
        usort($radii, fn (array $a, array $b) => $a['value'] <=> $b['value']);
        $index = 1;
        foreach ($radii as $radius) {
            $name = $radius['label'] === 'pill' ? 'radius-pill' : 'radius-'.$index++;
            $tokens[] = ['group' => 'radius', 'name' => $name, 'type' => 'dimension', 'value' => $radius['label'] === 'pill' ? '9999px' : $radius['value'].'px'];
        }

        foreach (array_values((array) ($guide['shadows'] ?? [])) as $index => $shadow) {
            $tokens[] = ['group' => 'shadow', 'name' => 'shadow-'.($index + 1), 'type' => 'shadow', 'value' => $shadow['value']];
        }

        return $tokens;
    }

    // ──────────────────────────────────────────────
    // 3. designMd()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $guide */
    public function designMd(array $guide): string
    {
        $name = (string) ($guide['website']['name'] ?? 'This site');
        $lines = ["# {$name} design system", '', '> Taken from the live site by UI Garage ('.($guide['website']['url'] ?? '').'). Values are measured, not official.', ''];

        $lines[] = '## Summary';
        $lines[] = '';
        $lines[] = (string) ($guide['summary'] ?? '');
        $lines[] = '';

        $lines[] = '## Typography';
        $lines[] = '';
        foreach ((array) ($guide['fonts'] ?? []) as $font) {
            $lines[] = "- **{$font['name']}** ({$font['source']}): ".implode(', ', $font['roles']).'. Weights '.implode(', ', $font['weights']).'.';
        }
        $lines[] = '';
        $lines[] = '| Role | Font | Size | Weight | Line height | Letter spacing |';
        $lines[] = '|---|---|---|---|---|---|';
        foreach ((array) ($guide['type_scale'] ?? []) as $role) {
            $lines[] = "| {$role['role']} | {$role['font']} | {$role['size']}px | {$role['weight']} | ".($role['line_height'] ?? 'normal').' | '.$role['letter_spacing'].'em |';
        }
        $lines[] = '';

        $lines[] = '## Colour';
        $lines[] = '';
        foreach ((array) ($guide['colors'] ?? []) as $role => $colors) {
            if ($colors !== []) {
                $lines[] = '- **'.ucfirst($role).'**: '.implode(', ', array_map(fn (array $color) => $color['hex'], $colors));
            }
        }
        $lines[] = '';

        if (isset($guide['spacing']['base'])) {
            $lines[] = '## Spacing';
            $lines[] = '';
            $lines[] = "Base unit {$guide['spacing']['base']}px. Steps in use: ".implode(', ', array_map(fn ($step) => $step.'px', $guide['spacing']['steps'])).'.';
            $lines[] = '';
        }

        $lines[] = '## Radius';
        $lines[] = '';
        foreach ((array) ($guide['radius'] ?? []) as $radius) {
            $lines[] = '- '.($radius['label'] === 'pill' ? 'pill (9999px)' : $radius['value'].'px')." ({$radius['uses']} uses)";
        }
        $lines[] = '';

        $lines[] = '## Shadows';
        $lines[] = '';
        foreach ((array) ($guide['shadows'] ?? []) as $shadow) {
            $lines[] = "- `{$shadow['value']}`";
        }
        $lines[] = '';

        $lines[] = '## Buttons';
        $lines[] = '';
        foreach ((array) ($guide['buttons'] ?? []) as $button) {
            $padding = $button['padding'] !== null ? " padding {$button['padding'][0]}px {$button['padding'][1]}px," : '';
            $surface = $button['variant'] === 'filled' ? "background {$button['background']}," : "border {$button['border']},";
            $radius = $button['radius'] >= SpacingScale::PILL ? 'pill' : $button['radius'].'px';
            $lines[] = "- **{$button['variant']}**: {$surface} text {$button['color']}, radius {$radius},{$padding} {$button['font_size']}px / {$button['font_weight']}";
        }
        $lines[] = '';

        $lines[] = '## How to use';
        $lines[] = '';
        $lines[] = 'Use these values as a starting point, not as a copy of the brand. The CSS variables below use the same names as the tailwind.css and tokens.json downloads.';
        $lines[] = '';
        $lines[] = '```css';
        $lines[] = rtrim($this->css($guide));
        $lines[] = '```';

        return implode("\n", $lines)."\n";
    }

    // ──────────────────────────────────────────────
    // 4. tailwind()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $guide */
    public function tailwind(array $guide): string
    {
        return $this->block('@theme', $guide);
    }

    // ──────────────────────────────────────────────
    // 5. css()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $guide */
    public function css(array $guide): string
    {
        return $this->block(':root', $guide);
    }

    /** @param array<string, mixed> $guide */
    private function block(string $selector, array $guide): string
    {
        $name = (string) ($guide['website']['name'] ?? 'site');

        return $this->tokenBlock($selector, $this->tokens($guide), "{$name} style guide by UI Garage. Measured from the live site.");
    }

    // ──────────────────────────────────────────────
    // 6. json()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $guide */
    public function json(array $guide): string
    {
        $tree = [];
        foreach ($this->tokens($guide) as $token) {
            $tree[$token['group']][$token['name']] = ['$value' => $token['value'], '$type' => $token['type']];
        }

        return json_encode($tree, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    // ──────────────────────────────────────────────
    // 7. Helpers
    // ──────────────────────────────────────────────
    // A generic fallback keeps the stack usable where the font is missing.
    private function fontStack(string $name, string $role): string
    {
        $fallback = $role === 'code' ? 'ui-monospace, monospace' : 'ui-sans-serif, system-ui, sans-serif';

        return "\"{$name}\", {$fallback}";
    }

    private function rem(int $px): string
    {
        return rtrim(rtrim(number_format($px / 16, 4, '.', ''), '0'), '.').'rem';
    }

    // ──────────────────────────────────────────────
    // 8. forSection()
    // ──────────────────────────────────────────────
    // A section has no roles (we cannot tell its heading font from its
    // body font for sure), so values are numbered by how much they are
    // used: font-1 is the main font, text-1 the largest size. Same token
    // kinds and units as the site guide, so the two paste together.
    /**
     * @param  array<string, mixed>  $style  from SectionStyle::present()
     * @return list<array{group: string, name: string, type: string, value: string|int|float}>
     */
    public function forSection(array $style): array
    {
        $tokens = [];
        $add = function (string $group, string $prefix, string $type, array $values, callable $format) use (&$tokens) {
            foreach (array_values($values) as $index => $value) {
                $tokens[] = ['group' => $group, 'name' => "{$prefix}-".($index + 1), 'type' => $type, 'value' => $format($value)];
            }
        };

        $add('font', 'font', 'fontFamily', (array) ($style['fonts'] ?? []), fn (string $name) => $this->fontStack($name, 'body'));
        $add('text', 'text', 'dimension', (array) ($style['sizes'] ?? []), fn (int $px) => $this->rem($px));
        $add('weight', 'font-weight', 'fontWeight', (array) ($style['weights'] ?? []), fn (int $weight) => $weight);
        $add('color', 'color-text', 'color', (array) ($style['colors'] ?? []), fn (string $hex) => $hex);
        $add('color', 'color-surface', 'color', (array) ($style['surfaces'] ?? []), fn (string $hex) => $hex);
        $add('spacing', 'spacing', 'dimension', (array) ($style['gaps'] ?? []), fn (int $px) => $this->rem($px));
        $add('radius', 'radius', 'dimension', (array) ($style['radii'] ?? []), fn (int $px) => $px >= 999 ? '9999px' : "{$px}px");
        $add('shadow', 'shadow', 'shadow', (array) ($style['shadows'] ?? []), fn (string $shadow) => $shadow);

        return $tokens;
    }

    /** @param array<string, mixed> $style */
    public function sectionCss(array $style): string
    {
        return $this->tokenBlock(':root', $this->forSection($style), 'Section style by UI Garage. Measured from the live site.');
    }

    /** @param array<string, mixed> $style */
    public function sectionTailwind(array $style): string
    {
        return $this->tokenBlock('@theme', $this->forSection($style), 'Section style by UI Garage. Measured from the live site.');
    }

    // One custom property per line, a blank line between groups.
    /** @param list<array{group: string, name: string, type: string, value: string|int|float}> $tokens */
    private function tokenBlock(string $selector, array $tokens, string $comment): string
    {
        $lines = ["/* {$comment} */", "{$selector} {"];
        $group = null;
        foreach ($tokens as $token) {
            if ($group !== null && $group !== $token['group']) {
                $lines[] = '';
            }
            $group = $token['group'];
            $lines[] = "  --{$token['name']}: {$token['value']};";
        }
        $lines[] = '}';

        return implode("\n", $lines)."\n";
    }
}
