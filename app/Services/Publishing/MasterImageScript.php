<?php

/**
 * MasterImageScript
 *
 * The shared plumbing of the image builders: copy a private master to a
 * local temp file, run the sharp script on it, and store its outputs on
 * the public disk.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. copyMaster() - stream one master from its disk to a local temp file
 * 2. run()        - call resources/node/publish-images.mjs
 * 3. store()      - copy one output file to the public disk
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/publish-images-script.md
 * @see App\Services\Publishing\SectionImageBuilder - section crops
 * @see App\Services\Publishing\PageImageBuilder    - page tiles and card
 */

namespace App\Services\Publishing;

use App\Exceptions\PublishImagesException;
use App\Models\Capture;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class MasterImageScript
{
    // ──────────────────────────────────────────────
    // 1. copyMaster()
    // ──────────────────────────────────────────────
    // The master may live on object storage, so it is copied to a local
    // temp file the Node script can read. Stream to stream, so a 100 MB
    // master never sits in memory.
    public function copyMaster(Capture $capture, string $tempDir): string
    {
        $device = $capture->device->value;
        $masterPath = "{$tempDir}/{$device}.png";

        // A second builder in the same publish reuses the copy.
        if (File::exists($masterPath)) {
            return $masterPath;
        }

        $stream = Storage::disk(config('uigarage.publishing.masters_disk'))->readStream($capture->master_path);
        if ($stream === null) {
            throw new PublishImagesException("Master missing for {$device}.");
        }

        $local = fopen($masterPath, 'wb');
        if ($local === false) {
            throw new PublishImagesException("Could not write a temp file for {$device}.");
        }
        stream_copy_to_stream($stream, $local);
        fclose($local);
        fclose($stream);

        return $masterPath;
    }

    // ──────────────────────────────────────────────
    // 2. run()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $input */
    public function run(array $input): void
    {
        $result = Process::timeout((int) config('uigarage.publishing.timeout'))
            ->input((string) json_encode($input))
            ->run([config('uigarage.publishing.node_binary'), config('uigarage.publishing.script')]);

        if ($result->failed()) {
            $output = json_decode($result->output(), true);
            $message = is_array($output) && isset($output['error']) ? (string) $output['error'] : $result->errorOutput();

            throw new PublishImagesException('Image script failed: '.mb_substr($message, 0, 500));
        }
    }

    // ──────────────────────────────────────────────
    // 3. store()
    // ──────────────────────────────────────────────
    public function store(string $localPath, string $target): void
    {
        $stored = Storage::disk(config('uigarage.publishing.public_disk'))->put($target, File::get($localPath), 'public');

        if (! $stored) {
            throw new PublishImagesException("Could not store {$target}.");
        }
    }
}
