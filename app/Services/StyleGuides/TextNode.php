<?php

/**
 * TextNode
 *
 * One piece of text from a section's stored layout tree, flattened for
 * the style guide rules: its type, style and where it sits, plus the
 * section it came from (for specimens).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fields      - type, level, text, style values, box, section id
 * 2. fromTree()  - every text, link, heading and button node of a tree
 * 3. styleKey()  - "font|size|weight", how nodes are grouped
 * ---------------------------------------------------------
 *
 * @see station/lib/structure.mjs - where the tree is read
 */

namespace App\Services\StyleGuides;

use App\Support\Fonts\FontName;

final class TextNode
{
    // ──────────────────────────────────────────────
    // 1. Fields
    // ──────────────────────────────────────────────
    /**
     * @param  array{x: int, y: int, w: int, h: int}|null  $box  CSS px from the section's top-left
     * @param  array<string, mixed>  $style  the raw node style (button surfaces included)
     */
    public function __construct(
        public readonly string $type,
        public readonly ?int $level,
        public readonly string $text,
        public readonly string $font,
        public readonly int $size,
        public readonly int $weight,
        public readonly ?float $lineHeight,
        public readonly float $tracking,
        public readonly ?string $transform,
        public readonly ?string $color,
        public readonly ?array $box,
        public readonly int $sectionId,
        public readonly array $style,
    ) {}

    // ──────────────────────────────────────────────
    // 2. fromTree()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $tree
     * @return list<self>
     */
    public static function fromTree(array $tree, int $sectionId): array
    {
        $nodes = [];
        $visit = function (array $node) use (&$visit, &$nodes, $sectionId): void {
            $type = (string) ($node['type'] ?? '');
            $style = is_array($node['style'] ?? null) ? $node['style'] : [];

            if (in_array($type, ['heading', 'text', 'link', 'button'], true) && ($style['size'] ?? 0) > 0) {
                $box = $node['box'] ?? null;
                $nodes[] = new self(
                    type: $type,
                    level: isset($node['level']) ? (int) $node['level'] : null,
                    text: trim((string) ($node['text'] ?? '')),
                    // "__Inter_a1b2c3" or "Inter var" become "Inter", the name
                    // the fonts table and the guide's font list use.
                    font: FontName::normalise((string) ($style['font'] ?? '')) ?? (string) ($style['font'] ?? ''),
                    size: (int) $style['size'],
                    weight: (int) ($style['weight'] ?? 400),
                    lineHeight: is_numeric($style['lineHeight'] ?? null) ? (float) $style['lineHeight'] : null,
                    tracking: (float) ($style['tracking'] ?? 0),
                    transform: isset($style['transform']) ? (string) $style['transform'] : null,
                    color: isset($style['color']) ? (string) $style['color'] : null,
                    box: is_array($box) && isset($box['x'], $box['y'], $box['w'], $box['h'])
                        ? ['x' => (int) $box['x'], 'y' => (int) $box['y'], 'w' => (int) $box['w'], 'h' => (int) $box['h']]
                        : null,
                    sectionId: $sectionId,
                    style: $style,
                );
            }

            foreach ((array) ($node['children'] ?? []) as $child) {
                if (is_array($child)) {
                    $visit($child);
                }
            }
        };
        $visit($tree);

        return $nodes;
    }

    // ──────────────────────────────────────────────
    // 3. styleKey()
    // ──────────────────────────────────────────────
    public function styleKey(): string
    {
        return "{$this->font}|{$this->size}|{$this->weight}";
    }
}
