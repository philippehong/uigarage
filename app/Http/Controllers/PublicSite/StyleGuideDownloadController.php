<?php

/**
 * StyleGuideDownloadController
 *
 * Pro downloads of a website's style guide (spec 006, US1):
 * DESIGN.md, tailwind.css, variables.css and tokens.json. The `pro`
 * middleware answers 403 for everyone else.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - find the guide, export the format, send it as a file
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideExporter
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\StyleGuides\StyleGuideExporter;
use Illuminate\Http\Response;

class StyleGuideDownloadController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(Website $website, string $format, StyleGuideExporter $exporter): Response
    {
        $guide = $website->styleGuide;
        abort_if($website->published_at === null || $guide === null || ! isset(StyleGuideExporter::FORMATS[$format]), 404);

        return response($exporter->export($format, $guide->data), 200, [
            'Content-Type' => StyleGuideExporter::FORMATS[$format]['type'],
            'Content-Disposition' => 'attachment; filename="'.$exporter->filename($format, $guide->data).'"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
