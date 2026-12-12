<?php

/**
 * PageVersions
 *
 * Keeps every published state of a page (spec 010). Two moments:
 *   - publish: record() saves the capture dates and section cuts. The
 *     version points at the live master files, so nothing is copied yet.
 *   - recapture: keepMaster() runs just before the station overwrites a
 *     master. If a version still points at that file, it is copied to the
 *     version's own folder first. So storage only grows when a page really
 *     gets a new picture.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. record()      - save the published state, or refresh the last one
 * 2. keepMaster()  - copy a master a version still needs before it changes
 * 3. Snapshots     - captures and sections as plain arrays
 * ---------------------------------------------------------
 *
 * @see App\Jobs\PublishPageJob - calls record()
 * @see App\Http\Controllers\Station\MasterUploadController - calls keepMaster()
 */

namespace App\Services\Versions;

use App\Models\Capture;
use App\Models\Page;
use App\Models\PageVersion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PageVersions
{
    // ──────────────────────────────────────────────
    // 1. record()
    // ──────────────────────────────────────────────
    // Republishing the same pictures (an editor fixed a cut) refreshes the
    // last version instead of adding one: a version is one set of pictures.
    public function record(Page $page): PageVersion
    {
        $page->loadMissing(['captures', 'sections']);
        $captures = $this->captures($page);
        $sections = $this->sections($page);
        $latest = $page->versions()->orderByDesc('number')->first();

        if ($latest !== null && $this->sameCaptures($latest->captures, $captures)) {
            $latest->update(['sections' => $sections, 'published_at' => $page->published_at ?? now()]);

            return $latest;
        }

        return $page->versions()->create([
            'number' => ($latest->number ?? 0) + 1,
            'captured_at' => collect($captures)->max('captured_at'),
            'published_at' => $page->published_at ?? now(),
            'captures' => $captures,
            'sections' => $sections,
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. keepMaster()
    // ──────────────────────────────────────────────
    // Called with the capture about to be replaced. Every version whose
    // entry still points at the live file gets its own copy.
    public function keepMaster(Capture $capture): void
    {
        $disk = Storage::disk(config('uigarage.publishing.masters_disk'));
        $device = $capture->device->value;

        $versions = PageVersion::query()->where('page_id', $capture->page_id)->get();
        foreach ($versions as $version) {
            $entries = $version->captures;
            foreach ($entries as $index => $entry) {
                if ($entry['device'] !== $device || $entry['master_path'] !== $capture->master_path) {
                    continue;
                }
                if (! $disk->exists($capture->master_path)) {
                    Log::warning('PageVersions: master missing, version keeps no image', [
                        'page_id' => $capture->page_id, 'device' => $device, 'version' => $version->number,
                    ]);

                    continue;
                }
                $target = dirname($capture->master_path, 3)."/versions/{$version->number}/{$device}.png";
                $disk->copy($capture->master_path, $target);
                $entries[$index]['master_path'] = $target;
            }
            if ($entries !== $version->captures) {
                $version->update(['captures' => $entries]);
            }
        }
    }

    // ──────────────────────────────────────────────
    // 3. Snapshots
    // ──────────────────────────────────────────────
    /** @return array<int, array<string, mixed>> */
    private function captures(Page $page): array
    {
        return $page->captures
            ->sortBy(fn (Capture $capture) => $capture->device->value)
            ->map(fn (Capture $capture) => [
                'device' => $capture->device->value,
                'master_path' => $capture->master_path,
                'width' => $capture->width,
                'height' => $capture->height,
                'css_width' => $capture->css_width,
                'density' => $capture->density,
                'file_size' => $capture->file_size,
                'browser_version' => $capture->browser_version,
                'captured_at' => $capture->captured_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function sections(Page $page): array
    {
        return $page->sections
            ->where('is_hidden', false)
            ->sortBy('position')
            ->map(fn ($section) => [
                'section_id' => $section->id,
                'position' => $section->position,
                'slug' => $section->slug,
                'section_type_id' => $section->section_type_id,
                'title' => $section->title,
                'description' => $section->description,
                'boxes' => $section->boxes,
            ])
            ->values()
            ->all();
    }

    // The same pictures means the same devices with the same capture dates.
    /**
     * @param  array<int, array<string, mixed>>  $old
     * @param  array<int, array<string, mixed>>  $new
     */
    private function sameCaptures(array $old, array $new): bool
    {
        $dates = fn (array $list) => collect($list)->mapWithKeys(fn ($c) => [$c['device'] => $c['captured_at']])->sortKeys()->all();

        return $dates($old) === $dates($new);
    }
}
