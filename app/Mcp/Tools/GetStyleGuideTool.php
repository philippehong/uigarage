<?php

/**
 * GetStyleGuideTool (MCP "get_style_guide")
 *
 * A website's style guide as DESIGN.md, Tailwind @theme, CSS variables or
 * tokens.json, the same text as the Pro downloads (spec 009, US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. schema() - site, format
 * 2. handle() - Pro check, lookup, exporter text
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideExporter
 */

namespace App\Mcp\Tools;

use App\Mcp\Support\McpCatalog;
use App\Mcp\Support\ProGate;
use App\Services\StyleGuides\StyleGuideExporter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_style_guide')]
#[Description('Get the style guide UI Garage measured from a website: fonts, type scale, colours, spacing, radii and shadows. Formats: design-md (default), tailwind, css, json.')]
#[IsReadOnly]
#[IsIdempotent]
class GetStyleGuideTool extends Tool
{
    public function __construct(private StyleGuideExporter $exporter) {}

    // ──────────────────────────────────────────────
    // 1. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site' => $schema->string()->description('Site slug, e.g. "stripe".')->required(),
            'format' => $schema->string()->enum(array_keys(StyleGuideExporter::FORMATS))->description('Default design-md.'),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(Request $request): Response
    {
        if ($refusal = ProGate::refuse($request->user())) {
            return $refusal;
        }

        $input = $request->validate([
            'site' => ['required', 'string', 'max:100'],
            'format' => ['nullable', Rule::in(array_keys(StyleGuideExporter::FORMATS))],
        ]);

        $website = McpCatalog::website($input['site']);

        if ($website === null) {
            return Response::error("Not found: {$input['site']}. Use search_pages to find site slugs.");
        }

        $guide = $website->styleGuide;

        if ($guide === null) {
            return Response::text("No style guide yet for {$website->name}.");
        }

        return Response::text($this->exporter->export($input['format'] ?? 'design-md', $guide->data));
    }
}
