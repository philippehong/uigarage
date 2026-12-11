<?php

/**
 * GetSectionTool (MCP "get_section")
 *
 * One section on one device: a signed HD image link and the full
 * structured data (layout tree, tokens, text) the capture station
 * measured, so an agent can rebuild it (spec 009, US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. schema() - site, page, section, device
 * 2. handle() - Pro check, lookup, section detail
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Support\McpCatalog::sectionDetail()
 */

namespace App\Mcp\Tools;

use App\Enums\Device;
use App\Mcp\Support\McpCatalog;
use App\Mcp\Support\ProGate;
use App\Models\Section;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_section')]
#[Description('Get one section of a UI Garage page on one device: a 24-hour HD image link, its box, colours and the full structured data (layout tree, design tokens, text). Use it to rebuild the section in code.')]
#[IsReadOnly]
#[IsIdempotent]
class GetSectionTool extends Tool
{
    // ──────────────────────────────────────────────
    // 1. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site' => $schema->string()->description('Site slug, e.g. "stripe".')->required(),
            'page' => $schema->string()->description('Page slug, e.g. "pricing".')->required(),
            'section' => $schema->string()->description('Section slug from get_page or search_pages.')->required(),
            'device' => $schema->string()->enum(['desktop', 'tablet', 'mobile'])->description('Default desktop.'),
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
            'page' => ['required', 'string', 'max:200'],
            'section' => ['required', 'string', 'max:200'],
            'device' => ['nullable', Rule::enum(Device::class)],
        ]);

        $website = McpCatalog::website($input['site']);
        $page = $website ? McpCatalog::page($website, $input['page']) : null;
        $section = $page?->visibleSections()->first(fn (Section $section) => $section->slug === $input['section']);

        if ($page === null || $section === null) {
            return Response::error("Not found: {$input['site']}/{$input['page']}#{$input['section']}. Use get_page to list sections.");
        }

        $device = Device::from($input['device'] ?? Device::Desktop->value);

        if ($section->box($device) === null) {
            $on = implode(', ', array_map(fn (Device $d) => $d->value, $section->devices()));

            return Response::error("This section was not captured on {$device->value}. Try: {$on}.");
        }

        return Response::json(McpCatalog::sectionDetail($page, $section, $device));
    }
}
