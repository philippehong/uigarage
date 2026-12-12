<?php

/**
 * SkillDownloadController
 *
 * GET /mcp-setup/skill (spec 011, US3): the "UI Garage design research"
 * agent skill as a zip, for Pro members. The skill is plain text and can
 * be shared, but it only works with the paid MCP server, which is the
 * real lock.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - build the zip in a temp file and send it
 * 2. files()    - the skill files, with {{APP_URL}} filled in
 * ---------------------------------------------------------
 *
 * @see resources/skills/uigarage-design-research/ - the skill source
 * @see resources/js/pages/mcp/setup.tsx - the Download skill button
 */

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class SkillDownloadController extends Controller
{
    public const SKILL = 'uigarage-design-research';

    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Files sit in a folder named after the skill, so unzipping into a
    // skills folder gives the layout Claude Code and Codex expect.
    public function __invoke(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'skill');
        if ($path === false) {
            throw new RuntimeException('Could not create a temp file for the skill zip.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not open the skill zip.');
        }
        foreach ($this->files() as $name => $content) {
            $zip->addFromString(self::SKILL."/{$name}", $content);
        }
        $zip->close();

        return response()->download($path, self::SKILL.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    // ──────────────────────────────────────────────
    // 2. files()
    // ──────────────────────────────────────────────
    // The source uses {{APP_URL}}, so local, staging and production each
    // hand out their own server address.
    /** @return array<string, string> */
    public static function files(): array
    {
        $files = [];
        foreach (File::files(resource_path('skills/'.self::SKILL)) as $file) {
            $files[$file->getFilename()] = str_replace('{{APP_URL}}', rtrim(url('/'), '/'), $file->getContents());
        }
        ksort($files);

        return $files;
    }
}
