<?php

/**
 * ButtonStyles
 *
 * The button styles a website uses, from the button leaves of its layout
 * trees: up to 2 filled styles and 1 outline style, each the most used
 * look of its kind.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()    - group buttons by look, keep the most used
 * 2. variant()  - filled, outline or text
 * 3. entry()    - one public button style
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleSample - collects the buttons
 * @see station/lib/layout.mjs pickCopy() - same "filled" rule
 */

namespace App\Services\StyleGuides;

use App\Support\Colors\Color;

class ButtonStyles
{
    private const KEEP = ['filled' => 2, 'outline' => 1];

    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    /**
     * @param  list<TextNode>  $buttons
     * @return list<array<string, mixed>>
     */
    public function build(array $buttons): array
    {
        $groups = [];
        foreach ($buttons as $button) {
            $variant = $this->variant($button);
            if (! isset(self::KEEP[$variant])) {
                continue;
            }
            $key = implode('|', [
                $variant,
                strtoupper((string) ($button->style['background'] ?? '')),
                strtoupper((string) $button->color),
                $button->style['radius'] ?? 0,
                $button->style['border'] ?? '',
            ]);
            $groups[$variant][$key][] = $button;
        }

        $list = [];
        foreach (self::KEEP as $variant => $keep) {
            $kinds = $groups[$variant] ?? [];
            uasort($kinds, fn (array $a, array $b) => count($b) <=> count($a));
            foreach (array_slice($kinds, 0, $keep) as $group) {
                $list[] = $this->entry($variant, $group[0], count($group));
            }
        }

        return $list;
    }

    // ──────────────────────────────────────────────
    // 2. variant()
    // ──────────────────────────────────────────────
    // Filled = a background at least half opaque, the same rule the
    // station uses for CTAs. Outline = a border without one.
    private function variant(TextNode $button): string
    {
        $background = Color::parse(is_string($button->style['background'] ?? null) ? $button->style['background'] : null);
        if ($background !== null && $background[3] >= 0.5) {
            return 'filled';
        }

        return isset($button->style['border']) ? 'outline' : 'text';
    }

    // ──────────────────────────────────────────────
    // 3. entry()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function entry(string $variant, TextNode $button, int $uses): array
    {
        $padding = array_values(array_map('intval', (array) ($button->style['padding'] ?? [])));
        $radius = (int) round((float) ($button->style['radius'] ?? 0));
        $background = Color::parse(is_string($button->style['background'] ?? null) ? $button->style['background'] : null);
        $color = Color::parse($button->color);

        return [
            'variant' => $variant,
            'background' => $variant === 'filled' && $background !== null ? Color::hex([$background[0], $background[1], $background[2]]) : null,
            'color' => $color !== null ? Color::hex([$color[0], $color[1], $color[2]]) : null,
            'border' => $variant === 'outline' ? (string) $button->style['border'] : null,
            'radius' => $radius >= 100 ? SpacingScale::PILL : $radius,
            'padding' => count($padding) === 4 ? [$padding[0], $padding[1]] : null,
            'font' => $button->font,
            'font_size' => $button->size,
            'font_weight' => $button->weight,
            'label' => mb_substr($button->text, 0, 40),
            'uses' => $uses,
        ];
    }
}
