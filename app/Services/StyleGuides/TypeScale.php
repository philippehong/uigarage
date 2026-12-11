<?php

/**
 * TypeScale
 *
 * Turns a website's text nodes into up to 8 type roles a designer would
 * name: display, h1, h2, h3, eyebrow, body, small, button (research R4).
 * Each role is the most used style for it, with a real sample and the
 * node to cut its specimen from.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()       - nodes -> roles, biggest first
 * 2. mostUsed()    - the most common style among some nodes
 * 3. role()        - one role's public values
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\TextNode
 * @see specs/006-site-style-guide/research.md R4
 */

namespace App\Services\StyleGuides;

use Illuminate\Support\Str;

class TypeScale
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    // Returns each role with a private `specimen_from` (section id and box)
    // that the builder uses to cut the specimen, then removes.
    /**
     * @param  list<TextNode>  $nodes
     * @return list<array<string, mixed>>
     */
    public function build(array $nodes): array
    {
        $texts = array_values(array_filter($nodes, fn (TextNode $node) => $node->type !== 'button' && $node->font !== ''));
        $headings = fn (int $level) => array_values(array_filter($texts, fn (TextNode $node) => $node->type === 'heading' && $node->level === $level));
        $roles = [];

        // Headings by level. Without any h1, the biggest heading stands in.
        $h1 = $this->mostUsed($headings(1));
        if ($h1 === null) {
            $allHeadings = array_values(array_filter($texts, fn (TextNode $node) => $node->type === 'heading'));
            usort($allHeadings, fn (TextNode $a, TextNode $b) => $b->size <=> $a->size);
            $h1 = $allHeadings[0] ?? null;
        }

        // Display: a size clearly above the h1 (a hero number, a giant word).
        $biggest = $texts;
        usort($biggest, fn (TextNode $a, TextNode $b) => $b->size <=> $a->size);
        if (isset($biggest[0]) && $h1 !== null && $biggest[0]->size >= $h1->size * 1.25) {
            $roles['display'] = $biggest[0];
        }
        if ($h1 !== null) {
            $roles['h1'] = $h1;
        }
        foreach ([2 => 'h2', 3 => 'h3'] as $level => $name) {
            $node = $this->mostUsed($headings($level));
            if ($node !== null && $node->styleKey() !== $h1?->styleKey()) {
                $roles[$name] = $node;
            }
        }

        // Body: the most used style of real sentences.
        $body = $this->mostUsed(array_values(array_filter(
            $texts,
            fn (TextNode $node) => $node->type !== 'heading' && mb_strlen($node->text) > 40,
        )));
        if ($body !== null) {
            $roles['body'] = $body;

            // Eyebrow: short, small, uppercase or letter-spaced text.
            $eyebrow = $this->mostUsed(array_values(array_filter(
                $texts,
                fn (TextNode $node) => $node->type !== 'heading'
                    && mb_strlen($node->text) <= 40
                    && $node->size <= $body->size * 1.1
                    && ($node->transform === 'uppercase' || $node->tracking / max(1, $node->size) >= 0.05),
            )));
            if ($eyebrow !== null) {
                $roles['eyebrow'] = $eyebrow;
            }

            // Small: the most used size under the body size.
            $small = $this->mostUsed(array_values(array_filter(
                $texts,
                fn (TextNode $node) => $node->type !== 'heading' && $node->size < $body->size && $node !== ($roles['eyebrow'] ?? null),
            )));
            if ($small !== null && $small->styleKey() !== ($roles['eyebrow'] ?? null)?->styleKey()) {
                $roles['small'] = $small;
            }
        }

        $button = $this->mostUsed(array_values(array_filter($nodes, fn (TextNode $node) => $node->type === 'button' && $node->font !== '')));
        if ($button !== null) {
            $roles['button'] = $button;
        }

        $order = ['display', 'h1', 'h2', 'h3', 'eyebrow', 'body', 'small', 'button'];

        $list = [];
        foreach ($order as $name) {
            if (isset($roles[$name])) {
                $list[] = $this->role($name, $roles[$name]);
            }
        }

        return $list;
    }

    // ──────────────────────────────────────────────
    // 2. mostUsed()
    // ──────────────────────────────────────────────
    // Groups by font, size and weight and returns the first node of the
    // biggest group. Ties go to the bigger size, then the first seen.
    /** @param list<TextNode> $nodes */
    private function mostUsed(array $nodes): ?TextNode
    {
        $groups = [];
        foreach ($nodes as $node) {
            $groups[$node->styleKey()][] = $node;
        }
        if ($groups === []) {
            return null;
        }
        uasort($groups, fn (array $a, array $b) => [count($b), $b[0]->size] <=> [count($a), $a[0]->size]);

        // Prefer a sample whose text is long enough to read.
        $group = reset($groups);
        foreach ($group as $node) {
            if (mb_strlen($node->text) >= 8 && $node->box !== null) {
                return $node;
            }
        }

        return $group[0];
    }

    // ──────────────────────────────────────────────
    // 3. role()
    // ──────────────────────────────────────────────
    // Line height as a ratio and letter spacing in em, the units a
    // designer copies into any stack.
    /** @return array<string, mixed> */
    private function role(string $name, TextNode $node): array
    {
        return [
            'role' => $name,
            'font' => $node->font,
            'size' => $node->size,
            'weight' => $node->weight,
            'line_height' => $node->lineHeight !== null && $node->size > 0 ? round($node->lineHeight / $node->size, 2) : null,
            'letter_spacing' => $node->size > 0 ? round($node->tracking / $node->size, 3) : 0.0,
            'case' => $node->transform === 'uppercase' ? 'uppercase' : null,
            'color' => $node->color,
            'sample' => Str::limit($node->text, 90),
            'specimen' => null,
            'specimen_from' => $node->box !== null ? ['section_id' => $node->sectionId, 'box' => $node->box] : null,
        ];
    }
}
