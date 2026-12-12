<?php

/**
 * PageFonts
 *
 * Saves which fonts a page uses. Two inputs: the station's `fonts` list
 * (family, role, weights, uses, source, file host) for new captures, and
 * the stored section layout trees for pages captured before spec 006
 * (`fonts:backfill`, source "unknown").
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. save()         - replace a page's fonts with a list, and categorise each font
 * 2. fromSections() - the same list worked out from stored layout trees
 * 3. roleOf()       - heading, body, button or code for one tree node
 * ---------------------------------------------------------
 *
 * @see App\Models\Font
 * @see specs/006-site-style-guide/contracts/station-api.md
 */

namespace App\Services\Fonts;

use App\Models\Font;
use App\Models\Page;
use App\Models\Section;
use App\Support\Fonts\FontName;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PageFonts
{
    public function __construct(private readonly FontCategorizer $categorizer) {}

    // ──────────────────────────────────────────────
    // 1. save()
    // ──────────────────────────────────────────────
    // Replace, never append, so a retake ends in the same state. Rows
    // for the same normalised font and role are added up ("Inter" and
    // "Inter var" are one font).
    // Each font also gets its category here (spec 012): Google's tags, its
    // name, or the CSS fallback the station saw ("fallback": "serif").
    /** @param list<array{family: string, role: string, weights?: list<int>, uses?: int, source?: string|null, file_host?: string|null, uncertain?: bool, fallback?: string|null}> $fonts */
    public function save(Page $page, array $fonts): void
    {
        $rows = [];

        foreach ($fonts as $entry) {
            $name = FontName::normalise($entry['family']);
            if ($name === null || FontName::isIconFont($name)) {
                continue;
            }

            $role = in_array($entry['role'], Font::ROLES, true) ? $entry['role'] : 'other';
            $source = in_array($entry['source'] ?? null, Font::SOURCES, true) ? (string) $entry['source'] : 'unknown';
            $font = Font::findOrMake($name, $source);
            $this->categorizer->categorize($font, $entry['fallback'] ?? null);
            $key = "{$font->id}|{$role}";

            $row = $rows[$key] ?? [
                'font_id' => $font->id,
                'role' => $role,
                'weights' => [],
                'uses' => 0,
                'file_host' => null,
                'is_uncertain' => true,
            ];
            $row['weights'] = array_values(array_unique([...$row['weights'], ...array_map('intval', $entry['weights'] ?? [])]));
            sort($row['weights']);
            $row['uses'] += (int) ($entry['uses'] ?? 0);
            $row['file_host'] ??= $entry['file_host'] ?? null;
            // One certain reading is enough to call the row certain.
            $row['is_uncertain'] = $row['is_uncertain'] && (bool) ($entry['uncertain'] ?? false);
            $rows[$key] = $row;
        }

        DB::transaction(function () use ($page, $rows) {
            DB::table('font_page')->where('page_id', $page->id)->delete();

            foreach ($rows as $row) {
                DB::table('font_page')->insert([
                    ...$row,
                    'page_id' => $page->id,
                    'weights' => json_encode($row['weights']),
                ]);
            }
        });
    }

    // ──────────────────────────────────────────────
    // 2. fromSections()
    // ──────────────────────────────────────────────
    // Every text and button node of every section's stored tree, grouped
    // by family and role. The source is unknown: only the station sees
    // where font files come from.
    /**
     * @param  Collection<int, Section>  $sections
     * @return list<array{family: string, role: string, weights: list<int>, uses: int, source: string, uncertain: bool}>
     */
    public function fromSections(Collection $sections): array
    {
        $groups = [];

        foreach ($sections as $section) {
            $tree = $section->structured_data['layout']['tree'] ?? null;
            if (! is_array($tree)) {
                continue;
            }

            $this->walk($tree, function (array $node) use (&$groups) {
                $family = $node['style']['font'] ?? null;
                if (! is_string($family) || $family === '') {
                    return;
                }
                $role = $this->roleOf($node);
                $key = "{$family}|{$role}";
                $groups[$key] ??= ['family' => $family, 'role' => $role, 'weights' => [], 'uses' => 0, 'source' => 'unknown', 'uncertain' => true];
                $weight = (int) ($node['style']['weight'] ?? 0);
                if ($weight > 0 && ! in_array($weight, $groups[$key]['weights'], true)) {
                    $groups[$key]['weights'][] = $weight;
                }
                $groups[$key]['uses']++;
            });
        }

        return array_values($groups);
    }

    // ──────────────────────────────────────────────
    // 3. roleOf()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $node */
    public function roleOf(array $node): string
    {
        $family = mb_strtolower((string) ($node['style']['font'] ?? ''));

        return match (true) {
            str_contains($family, 'mono') || str_contains($family, 'code') => 'code',
            ($node['type'] ?? null) === 'heading' => 'heading',
            ($node['type'] ?? null) === 'button' => 'button',
            default => 'body',
        };
    }

    /**
     * Calls $visit for every text-bearing node (heading, text, link, button).
     *
     * @param  array<string, mixed>  $node
     * @param  callable(array<string, mixed>): void  $visit
     */
    public function walk(array $node, callable $visit): void
    {
        if (in_array($node['type'] ?? null, ['heading', 'text', 'link', 'button'], true)) {
            $visit($node);
        }

        foreach ((array) ($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                $this->walk($child, $visit);
            }
        }
    }
}
