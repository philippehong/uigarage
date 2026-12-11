<?php

/**
 * SpecimenCutter
 *
 * Cuts one small image per type role from the desktop master, around
 * the real text the role was taken from (research R7). Shows the real
 * rendering without ever serving a font file.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. cut()          - role specimens per page master, stored as AVIF
 * 2. masterBox()    - text box (section-relative) -> box on the master
 * 3. publicPath()   - sites/{website}/style-guide/{role}.avif
 * 4. clear()        - remove the website's old specimens
 * ---------------------------------------------------------
 *
 * @see App\Services\Publishing\MasterImageScript - temp copy, script, storage
 * @see specs/006-site-style-guide/research.md R7
 */

namespace App\Services\StyleGuides;

use App\Enums\Device;
use App\Exceptions\PublishImagesException;
use App\Models\Capture;
use App\Models\Section;
use App\Models\Website;
use App\Services\Publishing\MasterImageScript;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SpecimenCutter
{
    private const PADDING = 12;

    private const MAX_WIDTH = 1200;

    public function __construct(private readonly MasterImageScript $script) {}

    // ──────────────────────────────────────────────
    // 1. cut()
    // ──────────────────────────────────────────────
    // A failed crop never fails the guide: the role just shows its sample
    // text instead of a picture (logged for us).
    /**
     * @param  list<array<string, mixed>>  $roles  type scale roles with `specimen_from`
     * @param  Collection<int, Section>  $sections  keyed by id, with page.captures loaded
     * @return array<string, string> role => public path
     */
    public function cut(Website $website, array $roles, Collection $sections): array
    {
        $this->clear($website);

        // One script run per page master, with every role found on it.
        $byPage = [];
        foreach ($roles as $role) {
            $from = $role['specimen_from'] ?? null;
            $section = is_array($from) ? $sections->get($from['section_id']) : null;
            $capture = $section?->page->capture(Device::Desktop);
            $box = ($section !== null && $capture !== null) ? $this->masterBox($section, $capture, $from['box']) : null;
            if ($box !== null) {
                $byPage[$section->page_id][] = ['role' => $role['role'], 'box' => $box, 'capture' => $capture];
            }
        }

        $paths = [];
        $tempDir = storage_path('app/tmp/style-guide-'.$website->id.'-'.Str::random(6));
        File::ensureDirectoryExists($tempDir);

        try {
            foreach ($byPage as $pageId => $items) {
                try {
                    $capture = $items[0]['capture'];
                    // Each page has its own master, so each gets its own folder.
                    $pageDir = "{$tempDir}/{$pageId}";
                    File::ensureDirectoryExists($pageDir);
                    $crops = array_map(fn (array $item) => [
                        'key' => $item['role'],
                        'box' => $item['box'],
                        'outputs' => [[
                            'name' => 'specimen',
                            'width' => self::MAX_WIDTH,
                            'mark' => 'none',
                            'path' => "{$pageDir}/{$item['role']}.avif",
                        ]],
                    ], $items);

                    $this->script->run([
                        'master' => $this->script->copyMaster($capture, $pageDir),
                        'density' => $capture->density,
                        'crops' => $crops,
                    ]);

                    foreach ($crops as $crop) {
                        $target = $this->publicPath($website, $crop['key']);
                        $this->script->store($crop['outputs'][0]['path'], $target);
                        $paths[$crop['key']] = $target;
                    }
                } catch (PublishImagesException $exception) {
                    Log::warning('Style guide specimen failed', [
                        'website_id' => $website->id,
                        'page_id' => $pageId,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        } finally {
            File::deleteDirectory($tempDir);
        }

        return $paths;
    }

    // ──────────────────────────────────────────────
    // 2. masterBox()
    // ──────────────────────────────────────────────
    // Text boxes are relative to the section element. Its page position is
    // `layout.origin` (newer captures). Older captures lack it: the section
    // box gives the top, and a centred element is assumed for the left.
    /**
     * @param  array{x: int, y: int, w: int, h: int}  $box
     * @return array{x: int, y: int, width: int, height: int}|null
     */
    public function masterBox(Section $section, Capture $capture, array $box): ?array
    {
        $sectionBox = $section->box(Device::Desktop);
        $layout = $section->structured_data['layout'] ?? [];
        if ($sectionBox === null || $box['w'] <= 0 || $box['h'] <= 0) {
            return null;
        }

        if (isset($layout['origin']['x'], $layout['origin']['y'])) {
            $left = (int) $layout['origin']['x'] + $box['x'];
            $top = (int) $layout['origin']['y'] + $box['y'];
        } else {
            $elementWidth = (int) ($layout['size']['width'] ?? $capture->css_width);
            $left = (int) max(0, ($capture->css_width - $elementWidth) / 2) + $box['x'];
            $top = $sectionBox['y'] + $box['y'];
        }

        // Pad, then keep inside the page and the section.
        $x = max(0, $left - self::PADDING);
        $y = max($sectionBox['y'], $top - self::PADDING);
        $right = min($capture->css_width, $left + $box['w'] + self::PADDING);
        $bottom = min($sectionBox['y'] + $sectionBox['height'], $top + $box['h'] + self::PADDING);

        if ($right - $x < 8 || $bottom - $y < 8) {
            return null;
        }

        return ['x' => $x, 'y' => $y, 'width' => $right - $x, 'height' => $bottom - $y];
    }

    // ──────────────────────────────────────────────
    // 3. publicPath()
    // ──────────────────────────────────────────────
    public function publicPath(Website $website, string $role): string
    {
        return "sites/{$website->id}/style-guide/{$role}.avif";
    }

    // ──────────────────────────────────────────────
    // 4. clear()
    // ──────────────────────────────────────────────
    public function clear(Website $website): void
    {
        Storage::disk(config('uigarage.publishing.public_disk'))->deleteDirectory("sites/{$website->id}/style-guide");
    }
}
