<?php

/**
 * StyleGuideEdits
 *
 * Applies an editor's fixes to a built style guide. The builder only
 * knows what the captures measured, so a cookie-banner colour can rank
 * as a brand colour, or a font can carry a foundry's odd name. Editors
 * fix that in admin (Websites > Style guide) and the fixes are stored on
 * the website, so every rebuild applies them again.
 *
 * Edits shape (websites.style_guide_edits, every key optional):
 *   summary      string   replaces the built summary
 *   brand_color  "#RRGGBB" moved to the front of the brand colours
 *   fonts        {slug: {label?, hidden?, main?}}   main fonts list first
 *   colors       {HEX: {label?, hidden?}}           applies in every role
 *   type_scale   {role: {label?, hidden?}}
 *   buttons      {key: {hidden?}}                   key from buttonKey()
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. apply()          - raw guide data + edits -> guide data as shown
 * 2. fonts()          - labels, hidden, main fonts first
 * 3. colors()         - labels, hidden, brand colour first
 * 4. labelled()       - labels and hidden for type styles
 * 5. buttonKey()      - stable key for one button style
 * 6. clean()          - drop empty edits before saving
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Websites\Pages\EditStyleGuide - where editors make them
 * @see App\Services\StyleGuides\StyleGuideBuilder           - applies them on every build
 */

namespace App\Services\StyleGuides;

class StyleGuideEdits
{
    // ──────────────────────────────────────────────
    // 1. apply()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>|null  $edits
     * @return array<string, mixed>
     */
    public function apply(array $raw, ?array $edits): array
    {
        if ($edits === null || $edits === []) {
            return $raw;
        }

        $data = $raw;

        $summary = trim((string) ($edits['summary'] ?? ''));
        if ($summary !== '') {
            $data['summary'] = $summary;
        }

        $data['fonts'] = $this->fonts((array) ($raw['fonts'] ?? []), (array) ($edits['fonts'] ?? []));
        $data['colors'] = $this->colors((array) ($raw['colors'] ?? []), (array) ($edits['colors'] ?? []), $edits['brand_color'] ?? null);

        // Pro parts are null for nobody here (raw data is complete), but a
        // guide with no type scale keeps its null.
        if (is_array($raw['type_scale'] ?? null)) {
            $data['type_scale'] = $this->labelled($raw['type_scale'], (array) ($edits['type_scale'] ?? []), 'role');
        }

        if (is_array($raw['buttons'] ?? null)) {
            $hidden = (array) ($edits['buttons'] ?? []);
            $data['buttons'] = array_values(array_filter(
                $raw['buttons'],
                fn ($button) => ! (is_array($button) && ($hidden[self::buttonKey($button)]['hidden'] ?? false)),
            ));
        }

        return $data;
    }

    // ──────────────────────────────────────────────
    // 2. fonts()
    // ──────────────────────────────────────────────
    // The label is shown; `name` stays the real family name, because the
    // page loads the font by it.
    /**
     * @param  array<int, mixed>  $fonts
     * @param  array<string, mixed>  $edits
     * @return list<array<string, mixed>>
     */
    private function fonts(array $fonts, array $edits): array
    {
        $kept = $this->labelled($fonts, $edits, 'slug');

        // Stable sort: main fonts first, the builder's order otherwise.
        $main = array_values(array_filter($kept, fn (array $font) => (bool) ($edits[$font['slug']]['main'] ?? false)));
        $rest = array_values(array_filter($kept, fn (array $font) => ! ($edits[$font['slug']]['main'] ?? false)));

        return [...$main, ...$rest];
    }

    // ──────────────────────────────────────────────
    // 3. colors()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $roles
     * @param  array<string, mixed>  $edits
     * @return array<string, list<array<string, mixed>>>
     */
    private function colors(array $roles, array $edits, mixed $brand): array
    {
        $edits = array_change_key_case($edits, CASE_UPPER);
        $out = [];
        foreach ($roles as $role => $colors) {
            $out[$role] = [];
            foreach ((array) $colors as $color) {
                if (! is_array($color) || ! is_string($color['hex'] ?? null)) {
                    continue;
                }
                $edit = (array) ($edits[strtoupper($color['hex'])] ?? []);
                if ($edit['hidden'] ?? false) {
                    continue;
                }
                $label = trim((string) ($edit['label'] ?? ''));
                $out[$role][] = $label !== '' ? [...$color, 'label' => $label] : $color;
            }
        }

        // The editor's brand colour goes first in Brand. Taken from any role,
        // so a colour the builder filed as an accent can be promoted.
        if (is_string($brand) && $brand !== '') {
            $hex = strtoupper($brand);
            $found = null;
            foreach ($out as $colors) {
                foreach ($colors as $color) {
                    if (strtoupper($color['hex']) === $hex) {
                        $found = $color;
                        break 2;
                    }
                }
            }
            if ($found !== null) {
                $others = array_values(array_filter($out['brand'] ?? [], fn (array $color) => strtoupper($color['hex']) !== $hex));
                $out['brand'] = [$found, ...$others];
            }
        }

        return $out;
    }

    // ──────────────────────────────────────────────
    // 4. labelled()
    // ──────────────────────────────────────────────
    // Drops hidden items and adds `label` where the editor set one.
    /**
     * @param  array<int, mixed>  $items
     * @param  array<string, mixed>  $edits
     * @return list<array<string, mixed>>
     */
    private function labelled(array $items, array $edits, string $key): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $edit = (array) ($edits[(string) ($item[$key] ?? '')] ?? []);
            if ($edit['hidden'] ?? false) {
                continue;
            }
            $label = trim((string) ($edit['label'] ?? ''));
            $out[] = $label !== '' ? [...$item, 'label' => $label] : $item;
        }

        return $out;
    }

    // ──────────────────────────────────────────────
    // 5. buttonKey()
    // ──────────────────────────────────────────────
    // Buttons have no id. Variant, colours and label tell them apart and
    // stay the same across rebuilds of the same site.
    /** @param  array<string, mixed>  $button */
    public static function buttonKey(array $button): string
    {
        return substr(sha1(implode('|', [
            $button['variant'] ?? '',
            strtoupper((string) ($button['background'] ?? '')),
            strtoupper((string) ($button['color'] ?? '')),
            $button['label'] ?? '',
        ])), 0, 12);
    }

    // ──────────────────────────────────────────────
    // 6. clean()
    // ──────────────────────────────────────────────
    // Keeps only edits that change something, so an untouched form saves
    // null and the guide shows exactly what was built.
    /**
     * @param  array<string, mixed>  $edits
     * @return array<string, mixed>|null
     */
    public static function clean(array $edits): ?array
    {
        $out = [];
        if (trim((string) ($edits['summary'] ?? '')) !== '') {
            $out['summary'] = trim((string) $edits['summary']);
        }
        if (is_string($edits['brand_color'] ?? null) && $edits['brand_color'] !== '') {
            $out['brand_color'] = strtoupper($edits['brand_color']);
        }

        foreach (['fonts', 'colors', 'type_scale', 'buttons'] as $part) {
            foreach ((array) ($edits[$part] ?? []) as $key => $edit) {
                $edit = array_filter([
                    'label' => trim((string) ($edit['label'] ?? '')),
                    'hidden' => (bool) ($edit['hidden'] ?? false),
                    'main' => (bool) ($edit['main'] ?? false),
                ]);
                if ($edit !== []) {
                    $out[$part][(string) $key] = $edit;
                }
            }
        }

        return $out === [] ? null : $out;
    }
}
